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

$gBitSmarty->assign( 'report', FisheyeNotLoaded::tvReport() );

$gBitSystem->display( 'bitpackage:fisheyemedia/not_loaded.tpl', KernelTools::tra( 'TV not loaded yet' ), [ 'display_mode' => 'display' ] );
