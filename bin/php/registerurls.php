#!/usr/bin/env php
<?php
/**
 * Adds the missing rows of stored enhanced links in ezurl_object_link. Run once after the update, from the root of
 * the installation:
 *
 *   php extension/exp_enhanced_link/bin/php/registerurls.php            # counts only
 *   php extension/exp_enhanced_link/bin/php/registerurls.php --write    # adds the rows
 *
 * @license GNU General Public License v2.0 (or any later version)
 */
require_once 'autoload.php';
require_once __DIR__ . '/../../classes/ngenhancedlinkurllinks.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array(
    'description' => "Registers the URLs of stored enhanced links in ezurl_object_link.\n" .
                     "Counts only, unless --write is given. Field values and URLs are never changed.",
    'use-session' => false,
    'use-modules' => false,
    'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[dry-run][write][batch-size:]', '', array(
    'dry-run' => 'Only count what is missing (default)',
    'write' => 'Add the missing rows',
    'batch-size' => 'Stored versions per batch (default 500)' ) );
$script->initialize();

if ( $options['dry-run'] && $options['write'] )
    $script->shutdown( 1, 'Use either --dry-run or --write.' );
$batchSize = $options['batch-size'] === null ? 500 : (int) $options['batch-size'];
if ( $batchSize < 1 )
    $script->shutdown( 1, '--batch-size must be 1 or more.' );

$write = (bool) $options['write'];
$links = new ngEnhancedLinkURLLinks( eZDB::instance(), $batchSize );
try
{
    $counts = $links->run( $write, function ( $attributeID, $version, $urlID ) use ( $cli ) {
        $cli->output( "URL $urlID no longer exists: attribute $attributeID, version $version" );
    } );
}
catch ( Throwable $e )
{
    $script->shutdown( 1, $e->getMessage() . ' Earlier batches are kept, run the script again.' );
}

$cli->output( "Stored versions:         {$counts['versions']}" );
$cli->output( "External links:          {$counts['external']}" );
$cli->output( "  URL as text, no id:    {$counts['without_id']}" );
$cli->output( "  already registered:    {$counts['linked']}" );
$cli->output( "  URL no longer exists:  {$counts['gone']} (not changed)" );
$cli->output( ( $write ? '  rows added:            ' : '  rows to add:           ' ) . $counts['missing'] );
if ( !$write && $counts['missing'] > 0 )
    $cli->output( 'Nothing was written. Add the rows with --write.' );

$script->shutdown( 0 );
