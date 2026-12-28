{strip}
<td>{$xrefInfo.xref_title|escape}</td>
<td>
	{* &name= carries the file name only so FancyZoom (which zooms links ending in an image extension) picks the link up *}
	<a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_extra_image.php?xref_id={$xrefInfo.xref_id}&amp;name={$xrefInfo.xkey_ext|escape:'url'}" target="_blank" rel="noopener">
		<img src="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_extra_image.php?xref_id={$xrefInfo.xref_id}" alt="{$xrefInfo.xkey_ext|escape}" style="max-height:90px; max-width:140px;" />
	</a>
</td>
<td>{$xrefInfo.data|escape}</td>
{include file="bitpackage:liberty/xref/dates_cell.tpl"}
{if $xrefAllowEdit|default:true}
<td>
	<span class="actionicon">
		{* every content type currently using this template (Film/Season/Program) implements
		   promoteImageToThumbnail() - edit_xref.php's own method_exists() check is the real
		   guard if that's ever not true, this is just "don't show a dead button". *}
		{if $gContent->hasUpdatePermission()}
			{smartlink ititle="Set as Thumbnail" ipackage="liberty" ifile="edit_xref.php" biticon="image-x-generic" content_id=$gContent->mInfo.content_id xref_id=$xrefInfo.xref_id fSetAsThumbnail=1}
		{/if}
		{if $gContent->hasUpdatePermission() && !$isHistory && $gBitUser->hasPermission( 'p_fisheye_upload' ) && $gContent->supportsAddImage() && $gContent->hasPicturesGallery()}
			<a title="{tr}Move to pictures{/tr}" href="{$smarty.const.FISHEYEMEDIA_PKG_URL}move_to_pictures.php?content_id={$gContent->mContentId}&amp;xref_id={$xrefInfo.xref_id}" onclick="return confirm('{tr}Move this image to the pictures folder?{/tr}');">{biticon ipackage="icons" iname="go-next" iexplain="Move to pictures"}</a>
		{/if}
		{if $gContent->hasUpdatePermission() && !$isHistory && !$xrefInfo.item_readonly}
			{smartlink ititle="Edit" ipackage="liberty" ifile="edit_xref.php" biticon="edit" content_id=$gContent->mInfo.content_id xref_id=$xrefInfo.xref_id}
		{/if}
		{if $gContent->hasUpdatePermission() && !$xrefProtected|default:false && !$xrefInfo.item_level}
			{if $isHistory}
				{smartlink ititle="Restore" ipackage="liberty" ifile="edit_xref.php" biticon="edit" content_id=$gContent->mInfo.content_id xref_id=$xrefInfo.xref_id expunge=-1}
			{else}
				{smartlink ititle="Archive" ipackage="liberty" ifile="edit_xref.php" biticon="archive-insert" content_id=$gContent->mInfo.content_id xref_id=$xrefInfo.xref_id expunge=1}
			{/if}
		{/if}
		{if $gContent->hasExpungePermission() && !$xrefProtected|default:false && !$xrefInfo.item_level}
			{smartlink ititle="Delete" ipackage="liberty" ifile="edit_xref.php" biticon="user-trash" content_id=$gContent->mInfo.content_id xref_id=$xrefInfo.xref_id expunge=3}
		{/if}
	</span>
</td>
{/if}
{/strip}
