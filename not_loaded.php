<?php
/**
 * What is on the disk but not loaded yet, for the TV shows: new show folders, season folders not registered under their show, seasons with
 * more episode files than are registered, and programs whose folder cannot be found. Read-only - see FisheyeNotLoaded; every row links to the
 * page that does the loading. Scanning every show takes a little while, so the page says how long it took.
 *
 * @package fisheyemedia
 */

namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty;

$gBitSystem->verifyPermission( 'p_fisheye_admin' );
set_time_limit( 300 );

// ?local=1 reports the Local Videos library, a separate area of work from the TV library.
$local = !empty( $_REQUEST['local'] );
$gBitSmarty->assign( 'local', $local );
$gBitSmarty->assign( 'report', FisheyeNotLoaded::tvReport( $local ) );

$gBitSystem->display( 'bitpackage:fisheyemedia/not_loaded.tpl', KernelTools::tra( $local ? 'Local Videos not loaded yet' : 'TV not loaded yet' ), [ 'display_mode' => 'display' ] );
