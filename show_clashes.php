<?php
/**
 * Sort out a show held twice: two seasons of one show that are the same season, and two shows with the same outside ids. Lists each clash
 * with what both sides hold and a suggested one to keep; only a POST with an explicit choice changes anything (see FisheyeClash).
 *
 * @package fisheyemedia
 */

namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty;

$gBitSystem->verifyPermission( 'p_fisheye_admin' );
set_time_limit( 300 );

$result = null;
if( !empty( $_POST['fKeepSeason'] ) ) {
	$result = FisheyeClash::resolveSeasons( (int)( $_POST['program_id'] ?? 0 ), (int)$_POST['fKeepSeason'], array_values( array_diff( array_map( 'intval', (array)( $_POST['group'] ?? [] ) ), [ (int)$_POST['fKeepSeason'] ] ) ) );
} elseif( !empty( $_POST['fKeepProgram'] ) ) {
	$result = FisheyeClash::mergePrograms( (int)$_POST['fKeepProgram'], (int)( $_POST['spare_id'] ?? 0 ) );
}

$gBitSmarty->assign( 'result', $result );
$gBitSmarty->assign( 'seasonClashes', FisheyeClash::seasonClashes() );
$gBitSmarty->assign( 'programClashes', FisheyeClash::programClashes() );
$gBitSystem->display( 'bitpackage:fisheyemedia/show_clashes.tpl', KernelTools::tra( 'Shows held twice' ), [ 'display_mode' => 'display' ] );
