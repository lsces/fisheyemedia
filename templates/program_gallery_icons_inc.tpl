<div class="floaticon">
	{include file="bitpackage:liberty/services_inc.tpl" serviceLocation='icon' serviceHash=$gContent->mInfo}
	{if $gContent->hasUpdatePermission()}
		{if $gContent->getTitle() eq 'Local Tutorials'}
			{* the tutorial workbench registers courses and loads their seasons and files - load_program.php has no part in this library *}
			{if $gBitUser->hasPermission( 'p_fisheye_admin' )}
				<a title="{tr}Tutorial workbench: every course folder and what is left to do{/tr}" href="{$smarty.const.FISHEYEMEDIA_PKG_URL}tutorial_workbench.php">{biticon ipackage="icons" iname="applications-education" iexplain="Tutorial workbench"}</a>
			{/if}
		{else}
			<a title="{tr}Load Seasons{/tr}" href="{$smarty.const.FISHEYEMEDIA_PKG_URL}load_program.php?gallery_id={$gContent->mGalleryId}">{biticon ipackage="icons" iname="bwfm-tv-load" iexplain="Load Seasons"}</a>
			{if $gBitUser->hasPermission( 'p_fisheye_admin' )}
				{if is_a( $gContent, '\\Bitweaver\\Fisheyemedia\\FisheyeProgram' ) && $gContent->isLocal()}
					<a title="{tr}Local Videos not loaded yet: new series and episodes on the disk{/tr}" href="{$smarty.const.FISHEYEMEDIA_PKG_URL}not_loaded.php?local=1">{biticon ipackage="icons" iname="edit-find" iexplain="Local Videos not loaded yet"}</a>
				{else}
					<a title="{tr}TV not loaded yet: new shows, seasons and episodes on the disk{/tr}" href="{$smarty.const.FISHEYEMEDIA_PKG_URL}not_loaded.php">{biticon ipackage="icons" iname="edit-find" iexplain="TV not loaded yet"}</a>
				{/if}
			{/if}
		{/if}
		<a title="{tr}Edit{/tr}" href="{$smarty.const.FISHEYE_PKG_URL}edit.php?gallery_id={$gContent->mGalleryId}">{biticon ipackage="icons" iname="edit"  iexplain="Edit"}</a>
		<a title="{tr}Image Order{/tr}" href="{$smarty.const.FISHEYE_PKG_URL}image_order.php?gallery_id={$gContent->mGalleryId}">{biticon ipackage="icons" iname="view-sort-ascending" iexplain="Image Order"}</a>
	{/if}
	{if $gContent->getPreference('is_public')}
		{biticon ipackage="icons" iname="emblem-important"  iexplain="Public"}
	{/if}
</div>
