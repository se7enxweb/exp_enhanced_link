<?php
/**
 * ngEnhancedLinkURLLinks, the class behind bin/php/registerurls.php, on an SQLite database in memory (no kernel):
 *
 *   php tests/ngenhancedlink_register_urls_test.php
 *
 *  REG-01 - counting writes nothing
 *  REG-02 - every stored version of an external link gets its row, in batches of any size
 *  REG-03 - a second run adds nothing, and existing rows stay
 *  REG-04 - a link whose URL is gone is reported and gets no row
 *  REG-05 - field values and URLs are not changed
 *  REG-06 - a failed batch is rolled back and the error is passed on
 *
 * Prints PASS/FAIL per check and a summary; the exit code is 1 on a failure.
 *
 * @license GNU General Public License v2.0 (or any later version)
 */

error_reporting( E_ALL );
set_error_handler( function ( $number, $message, $file, $line ) { throw new ErrorException( $message, 0, $number, $file, $line ); } );

/** The part of eZDBInterface that is used. */
class registerURLsTestDB
{
    public $failAt = 0;
    private $pdo;
    private $inserts = 0;
    public function __construct()
    {
        $this->pdo = new PDO( 'sqlite::memory:' );
        $this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
    }
    public function arrayQuery( $sql, $params = array() )
    {
        if ( isset( $params['limit'] ) )
            $sql .= " LIMIT {$params['limit']} OFFSET {$params['offset']}";
        return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
    }
    public function query( $sql )
    {
        if ( strpos( $sql, 'INSERT INTO ezurl_object_link' ) === 0 && ++$this->inserts === $this->failAt )
            return false;
        $this->pdo->exec( $sql );
        return true;
    }
    public function begin() { $this->pdo->beginTransaction(); }
    public function commit() { return $this->pdo->commit(); }
    public function rollback() { $this->pdo->rollBack(); }
    public function transactionCounter() { return $this->pdo->inTransaction() ? 1 : 0; }
}

require __DIR__ . '/../classes/ngenhancedlinkurllinks.php';

$failures = 0;
function registerCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}
function registerDatabase()
{
    $db = new registerURLsTestDB();
    $db->query( 'CREATE TABLE ezurl ( id INTEGER, url TEXT )' );
    $db->query( 'CREATE TABLE ezurl_object_link ( contentobject_attribute_id INTEGER, contentobject_attribute_version INTEGER, url_id INTEGER )' );
    $db->query( 'CREATE TABLE ezcontentobject_attribute ( id INTEGER, version INTEGER, data_type_string TEXT, data_text TEXT )' );
    $db->query( "INSERT INTO ezurl VALUES ( 1, '/one' ), ( 2, '/two' ), ( 3, '/unused' )" );
    $db->query( 'INSERT INTO ezurl_object_link VALUES ( 10, 2, 1 ), ( 90, 1, 1 )' );
    foreach ( array(
        array( 10, 1, 'ngenhancedlink', '{"type":"external","id":1}' ),
        array( 10, 2, 'ngenhancedlink', '{"type":"external","id":1}' ),
        array( 10, 3, 'ngenhancedlink', '{"type":"external","id":"2"}' ),
        array( 11, 1, 'ngenhancedlink', '{"type":"internal","id":1}' ),
        array( 12, 1, 'ngenhancedlink', '' ),
        array( 13, 1, 'ngenhancedlink', '{"type":"external","url":"/one"}' ),
        array( 14, 1, 'ngenhancedlink', '{"type":"external","id":99}' ),
        array( 15, 1, 'ezstring', '{"type":"external","id":1}' ),
        array( 16, 1, 'ngenhancedlink', '{"type":"external","id":2}' ),
    ) as $row )
        $db->query( "INSERT INTO ezcontentobject_attribute VALUES ( $row[0], $row[1], '$row[2]', '$row[3]' )" );
    return $db;
}
function registerRows( $db )
{
    $rows = array();
    foreach ( $db->arrayQuery( 'SELECT * FROM ezurl_object_link ORDER BY 1, 2, 3' ) as $row )
        $rows[] = implode( '-', $row );
    return $rows;
}
function registerContent( $db )
{
    return array( $db->arrayQuery( 'SELECT * FROM ezurl ORDER BY id' ),
                  $db->arrayQuery( 'SELECT * FROM ezcontentobject_attribute ORDER BY id, version' ) );
}

$before = array( '10-2-1', '90-1-1' );
$after = array( '10-1-1', '10-2-1', '10-3-2', '16-1-2', '90-1-1' );
$expected = array( 'versions' => 8, 'external' => 6, 'without_id' => 1, 'linked' => 1, 'missing' => 3, 'gone' => 1 );

$db = registerDatabase();
$content = registerContent( $db );
$links = new ngEnhancedLinkURLLinks( $db );
registerCheck( $links->run() === $expected && registerRows( $db ) === $before, 'REG-01 counting writes nothing' );

$ok = true;
$gone = array();
foreach ( array( 1, 2, 3, 8, 500 ) as $size )
{
    $db = registerDatabase();
    $links = new ngEnhancedLinkURLLinks( $db, $size );
    $gone = array();
    $counts = $links->run( true, function ( $id, $version, $urlID ) use ( &$gone ) { $gone[] = array( $id, $version, $urlID ); } );
    $ok = $ok && $counts === $expected && registerRows( $db ) === $after;
}
registerCheck( $ok, 'REG-02 every stored version has its row' );
registerCheck( $gone === array( array( 14, 1, 99 ) ), 'REG-04 a URL that is gone is reported' );

$counts = $links->run( true );
registerCheck( $counts['missing'] === 0 && $counts['linked'] === 4 && registerRows( $db ) === $after, 'REG-03 a second run adds nothing' );
registerCheck( registerContent( $db ) === $content, 'REG-05 values and URLs are unchanged' );

$db = registerDatabase();
$db->failAt = 2;
$links = new ngEnhancedLinkURLLinks( $db );
$error = null;
try
{
    $links->run( true );
}
catch ( RuntimeException $e )
{
    $error = $e;
}
registerCheck( $error !== null && registerRows( $db ) === $before, 'REG-06 a failed batch is rolled back' );

echo $failures === 0 ? "All checks passed\n" : "$failures checks failed\n";
exit( $failures === 0 ? 0 : 1 );
