<?php
/**
 * The rows of ezurl_object_link of an enhanced link, with small stand-ins for the kernel classes (no kernel, no
 * database):
 *
 *   php tests/ngenhancedlink_url_links_test.php
 *
 *  URL-01 - a URL stated by id gets its row, once, however often the version is stored
 *  URL-02 - a URL stated as text is registered and its id is kept in the value
 *  URL-03 - another URL replaces the row, and the URL that was used before stays
 *  URL-04 - internal and empty links, and a URL that does not exist, have no row
 *  URL-05 - the rows of other versions and of other fields are not touched
 *  URL-06 - removing a version removes its rows, removing the attribute removes all of its rows
 *  URL-07 - the URL still has a row, so it does not count as unused, when another field stops using it
 *
 * Prints PASS/FAIL per check and a summary; the exit code is 1 on a failure.
 *
 * @license GNU General Public License v2.0 (or any later version)
 */

error_reporting( E_ALL );
set_error_handler( function ( $number, $message, $file, $line ) { throw new ErrorException( $message, 0, $number, $file, $line ); } );

class eZDataType
{
    public function __construct( $string, $name, $properties = array() ) {}
    public static function register( $string, $class ) {}
}
class ezpI18n
{
    public static function tr( $context, $source ) { return $source; }
}
class eZDB
{
    public static function instance() { return new self(); }
    public function begin() {}
    public function commit() {}
    public function rollback() {}
    public function transactionCounter() { return 1; }
}
class eZURL
{
    public static $urls = array();
    private $id;
    public function __construct( $id ) { $this->id = $id; }
    public function attribute( $name ) { return $name === 'url' ? self::$urls[$this->id] : $this->id; }
    public static function fetch( $id ) { return isset( self::$urls[$id] ) ? new self( $id ) : null; }
    public static function registerURL( $url )
    {
        $id = array_search( $url, self::$urls, true );
        if ( $id === false )
        {
            $id = count( self::$urls ) + 1;
            self::$urls[$id] = $url;
        }
        return (string) $id;
    }
}
class eZURLObjectLink
{
    public static $rows = array();
    private $row;
    public static function create( $urlID, $attributeID, $version )
    {
        $link = new self();
        $link->row = array( (int) $urlID, (int) $attributeID, (int) $version );
        return $link;
    }
    public function store() { self::$rows[] = $this->row; }
    public static function fetchLinkList( $attributeID, $version, $asObject = true )
    {
        $list = array();
        foreach ( self::$rows as $row )
            if ( $row[1] === (int) $attributeID && $row[2] === (int) $version )
                $list[] = (string) $row[0];
        return $list;
    }
    public static function removeURLlinkList( $attributeID, $version )
    {
        self::$rows = array_values( array_filter( self::$rows, function ( $row ) use ( $attributeID, $version ) {
            return $row[1] !== (int) $attributeID || ( $version !== false && $row[2] !== (int) $version );
        } ) );
    }
}
class eZContentObjectAttribute
{
    private $values;
    public function __construct( $id, $version, $data )
    {
        $this->values = array( 'id' => $id, 'version' => $version, 'data_int' => 0, 'sort_key_string' => '',
                               'data_text' => $data === null ? '' : json_encode( $data ) );
    }
    public function attribute( $name ) { return $this->values[$name]; }
    public function setAttribute( $name, $value ) { $this->values[$name] = $value; }
}

require __DIR__ . '/../datatypes/ngenhancedlink/ngenhancedlinktype.php';

$failures = 0;
function linkCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}
/** Stores a value the way eZContentObjectAttribute::store() does. */
function linkStore( $id, $version, $data )
{
    $type = new ngEnhancedLinkType();
    $attribute = new eZContentObjectAttribute( $id, $version, $data );
    $type->storeObjectAttribute( $attribute );
    $type->postStore( $attribute );
    return $attribute;
}

eZURL::$urls = array( 1 => 'https://example.com/one', 2 => 'https://example.com/two' );

linkStore( 10, 1, array( 'type' => 'external', 'id' => 1 ) );
linkStore( 10, 1, array( 'type' => 'external', 'id' => 1 ) );
linkCheck( eZURLObjectLink::$rows === array( array( 1, 10, 1 ) ), 'URL-01 one row for a URL stated by id' );

$attribute = linkStore( 11, 1, array( 'type' => 'external', 'url' => 'https://example.com/neu/ü', 'label' => 'New' ) );
$value = json_decode( $attribute->attribute( 'data_text' ), true );
linkCheck( $value === array( 'type' => 'external', 'url' => 'https://example.com/neu/ü', 'label' => 'New', 'id' => 3 )
           && eZURLObjectLink::fetchLinkList( 11, 1 ) === array( '3' )
           && $attribute->attribute( 'sort_key_string' ) === 'https://example.com/neu/ü',
           'URL-02 a URL stated as text is registered' );

linkStore( 10, 2, array( 'type' => 'external', 'id' => 1 ) );
linkStore( 10, 2, array( 'type' => 'external', 'id' => 2 ) );
linkCheck( eZURLObjectLink::fetchLinkList( 10, 2 ) === array( '2' ) && isset( eZURL::$urls[1] ), 'URL-03 the row follows the URL' );
linkCheck( eZURLObjectLink::fetchLinkList( 10, 1 ) === array( '1' ) && eZURLObjectLink::fetchLinkList( 11, 1 ) === array( '3' ),
           'URL-05 other versions and fields keep their rows' );

$ok = true;
foreach ( array( array( 'type' => 'internal', 'id' => 1 ), null, array( 'type' => 'external', 'id' => 99 ), array( 'type' => 'external' ) ) as $data )
{
    linkStore( 12, 1, array( 'type' => 'external', 'id' => 1 ) );
    linkStore( 12, 1, $data );
    $ok = $ok && eZURLObjectLink::fetchLinkList( 12, 1 ) === array();
}
linkCheck( $ok, 'URL-04 no row without a URL' );

// A text used the same URL and no longer does
eZURLObjectLink::create( 1, 20, 1 )->store();
eZURLObjectLink::removeURLlinkList( 20, 1 );
linkCheck( in_array( array( 1, 10, 1 ), eZURLObjectLink::$rows, true ), 'URL-07 the URL is still linked' );

$type = new ngEnhancedLinkType();
$attribute = new eZContentObjectAttribute( 10, 2, null );
$type->deleteStoredObjectAttribute( $attribute, 2 );
$ok = eZURLObjectLink::fetchLinkList( 10, 2 ) === array() && eZURLObjectLink::fetchLinkList( 10, 1 ) === array( '1' );
linkStore( 10, 3, array( 'type' => 'external', 'id' => 2 ) );
$type->deleteStoredObjectAttribute( $attribute );
linkCheck( $ok && eZURLObjectLink::$rows === array( array( 3, 11, 1 ) ), 'URL-06 removed with the version and with the attribute' );

echo $failures === 0 ? "All checks passed\n" : "$failures checks failed\n";
exit( $failures === 0 ? 0 : 1 );
