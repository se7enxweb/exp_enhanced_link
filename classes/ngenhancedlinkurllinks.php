<?php
/**
 * Adds the rows that enhanced links stored by an earlier version of the extension miss in ezurl_object_link.
 *
 * Only adds link rows: field values and the rows of ezurl are never changed.
 *
 * @license GNU General Public License v2.0 (or any later version)
 */
class ngEnhancedLinkURLLinks
{
    private $db;
    private $batchSize;

    /**
     * @param eZDBInterface $db
     * @param int $batchSize Stored versions read, and written in one transaction, at a time
     */
    public function __construct( $db, $batchSize = 500 )
    {
        $this->db = $db;
        $this->batchSize = max( 1, (int) $batchSize );
    }

    /**
     * @param bool $write False only counts
     * @param callable|null $report Called with the attribute id, version and URL id of each link whose URL is gone
     * @return array Counts: versions, external, without_id (the URL is stated as text only), linked, missing, gone
     */
    public function run( $write = false, $report = null )
    {
        $counts = array( 'versions' => 0, 'external' => 0, 'without_id' => 0, 'linked' => 0, 'missing' => 0, 'gone' => 0 );
        $lastID = 0;
        $lastVersion = -1;
        do
        {
            $rows = $this->select( "SELECT id, version, data_text FROM ezcontentobject_attribute
                                    WHERE data_type_string = 'ngenhancedlink'
                                      AND ( id > $lastID OR ( id = $lastID AND version > $lastVersion ) )
                                    ORDER BY id, version", array( 'limit' => $this->batchSize, 'offset' => 0 ) );
            $links = array();
            foreach ( $rows as $row )
            {
                $lastID = (int) $row['id'];
                $lastVersion = (int) $row['version'];
                $counts['versions']++;
                $data = json_decode( (string) $row['data_text'], true );
                if ( !is_array( $data ) || !isset( $data['type'] ) || $data['type'] !== 'external' )
                    continue;

                $counts['external']++;
                $urlID = isset( $data['id'] ) && is_scalar( $data['id'] ) ? (int) $data['id'] : 0;
                if ( $urlID > 0 )
                    $links[] = array( $lastID, $lastVersion, $urlID );
                else
                    $counts['without_id']++;
            }
            if ( $links )
                $this->runBatch( $links, $write, $report, $counts );
        }
        while ( count( $rows ) === $this->batchSize );

        return $counts;
    }

    private function runBatch( array $links, $write, $report, array &$counts )
    {
        $urlIDs = implode( ', ', array_unique( array_column( $links, 2 ) ) );
        $attributeIDs = implode( ', ', array_unique( array_column( $links, 0 ) ) );
        $existing = array();
        foreach ( $this->select( "SELECT id FROM ezurl WHERE id IN ( $urlIDs )" ) as $row )
            $existing[(int) $row['id']] = true;
        $linked = array();
        foreach ( $this->select( "SELECT contentobject_attribute_id, contentobject_attribute_version, url_id
                                  FROM ezurl_object_link WHERE contentobject_attribute_id IN ( $attributeIDs )" ) as $row )
            $linked[(int) $row['contentobject_attribute_id'] . '-' . (int) $row['contentobject_attribute_version'] . '-' . (int) $row['url_id']] = true;

        $missing = array();
        foreach ( $links as $link )
        {
            if ( !isset( $existing[$link[2]] ) )
            {
                $counts['gone']++;
                if ( $report !== null )
                    call_user_func( $report, $link[0], $link[1], $link[2] );
            }
            elseif ( isset( $linked[implode( '-', $link )] ) )
                $counts['linked']++;
            else
                $missing[] = $link;
        }
        $counts['missing'] += count( $missing );
        if ( !$write || !$missing )
            return;

        $this->db->begin();
        try
        {
            foreach ( $missing as $link )
            {
                list( $attributeID, $version, $urlID ) = $link;
                // The conditions are checked again: an editor can store the same version meanwhile
                $done = $this->db->query( "INSERT INTO ezurl_object_link ( url_id, contentobject_attribute_id, contentobject_attribute_version )
                    SELECT ezurl.id, $attributeID, $version FROM ezurl
                    WHERE ezurl.id = $urlID AND NOT EXISTS (
                        SELECT 1 FROM ezurl_object_link l
                        WHERE l.url_id = $urlID AND l.contentobject_attribute_id = $attributeID AND l.contentobject_attribute_version = $version )" );
                if ( $done === false )
                    throw new RuntimeException( "The link row of attribute $attributeID, version $version could not be written." );
            }
        }
        catch ( Throwable $e )
        {
            if ( $this->db->transactionCounter() > 0 )
                $this->db->rollback();
            throw $e;
        }
        if ( $this->db->commit() === false )
            throw new RuntimeException( 'The link rows could not be written.' );
    }

    private function select( $sql, $params = array() )
    {
        $rows = $this->db->arrayQuery( $sql, $params );
        if ( !is_array( $rows ) )
            throw new RuntimeException( 'The database could not be read.' );

        return $rows;
    }
}
