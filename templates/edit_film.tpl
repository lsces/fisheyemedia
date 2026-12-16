{strip}
<div class="floaticon">
	{if $gContent->hasAdminPermission()}
		<a title="{tr}Delete Film{/tr}" href="{$smarty.const.FISHEYEMEDIA_PKG_URL}edit_film.php?content_id={$gContent->mContentId}&amp;delete=1">{biticon ipackage="icons" iname="user-trash" iexplain="Delete Film"}</a>
	{/if}
	{bithelp}
</div>

<div class="admin fisheye">
	<div class="header">
		<h1>{tr}Edit Film{/tr}: {$gContent->getTitle()|escape}</h1>
	</div>

	<div class="body">
		{formfeedback error=$errors}

		{if $fileMoveResult}
			<div class="alert alert-success">
				<p>{tr}The file was moved{/tr}: {$fileMoveResult.old|escape} &rarr; {$fileMoveResult.new|escape}</p>
				{if $fileMoveResult.copies}<p>{tr}Other copies still have the old path and need moving by hand{/tr}:</p>
				<ul>{foreach from=$fileMoveResult.copies item=copy}<li>{$copy|escape}</li>{/foreach}</ul>{/if}
			</div>
		{/if}

		{if $plexResult}
			<div class="alert alert-info">
				{if $plexResult.items}
					<p>{$plexResultLabel|escape}:</p>
					<ul>{foreach from=$plexResult.items item=line}<li>{$line|escape}</li>{/foreach}</ul>
				{else}
					<p>{$plexResultEmptyLabel|escape}</p>
				{/if}
			</div>
		{/if}

		{form id="editFilmForm"}
			<input type="hidden" name="content_id" value="{$gContent->mContentId}" />

			{jstabs}
				{jstab title="{tr}Film{/tr}"}
					{legend legend="Film Details"}
						<div class="form-group">
							{formlabel label="Title" for="title"}
							{forminput}
								<input type="text" class="form-control" name="title" id="title" value="{$gContent->getTitle()|escape}" />
							{/forminput}
						</div>
						<div class="form-group">
							{formlabel label="File" for="file_name"}
							{forminput}
								<input type="text" class="form-control" name="file_name" id="file_name" value="{$storedFilePath|escape}" />
								{if !$storedFileExists}<div class="alert alert-danger">{tr}There is no file at this path on disk.{/tr}</div>{/if}
								{formhelp note="The film's file under the storage root. If the file was renamed or moved on disk, correct the path here and Save - it is checked against the disk and must not belong to another film."}
							{/forminput}
						</div>
						<div class="form-group">
							{formlabel label="Description" for="edit"}
							{forminput}
								{* the editor every HTML description uses (the same as a book's) *}
								{textarea rows=8 edit=$gContent->mInfo.data formatguid=$gContent->mInfo.format_guid}
								{formhelp note="Auto-filled from Plex's own summary on Reload Metadata, if it finds a match - edit here directly for a film Plex doesn't have (or to override it)."}
							{/forminput}
						</div>
					{/legend}

					{if $gXrefInfo->mGroups}
						{jstabs}
							{foreach $gXrefInfo->mGroups as $xrefGroup}
								{include file=$gContent->getXrefListTemplate($xrefGroup->mTemplate)
									xrefGroup=$xrefGroup
									allow_add=true
									allow_edit=true}
							{/foreach}
						{/jstabs}
					{/if}
				{/jstab}
				{if $gContent->hasAdminPermission()}
				{jstab title="{tr}Collections{/tr}"}
					{legend legend="Folder"}
						<p>{tr}This film is in{/tr}: <strong>{$homeFolder|escape}</strong></p>
						<div class="form-group">
							{formlabel label="Move to folder" for="collection"}
							{forminput}
								<select name="collection" id="collection" class="form-control">
									{foreach from=$moveChoices key=galleryContentId item=galleryTitle}
										<option value="{$galleryContentId}">{$galleryTitle|escape}</option>
									{/foreach}
								</select>
								{formhelp note="The film's file, or its own folder with the extras if it has one, is moved into a folder of that name under Films, and the film is shown in that collection instead of this one. You are shown what will happen first."}
							{/forminput}
						</div>
						<div class="form-group">
							{formlabel label="or a new folder" for="new_collection"}
							{forminput}
								<input type="text" class="form-control" name="new_collection" id="new_collection" value="" />
								<input type="submit" class="btn btn-default" name="fMoveFolder" value="{tr}Move to folder{/tr}" />
								{formhelp note="A name here is used instead of the list: the folder and the collection are made if they are not there yet."}
							{/forminput}
						</div>
					{/legend}
					{legend legend="Also listed in"}
						{if $alsoListed}
						<ul>
							{foreach from=$alsoListed key=galleryContentId item=galleryTitle}
								<li>{$galleryTitle|escape} <a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}edit_film.php?content_id={$gContent->mContentId}&amp;fRemoveFrom[{$galleryContentId}]=1" onclick="return confirm('{tr}Stop listing this film in{/tr} {$galleryTitle|escape:javascript}?');">{tr}Remove{/tr}</a></li>
							{/foreach}
						</ul>
						{/if}
						<div class="form-group">
							{formlabel label="Also list in" for="also_collection"}
							{forminput}
								<select name="also_collection" id="also_collection" class="form-control">
									{foreach from=$alsoChoices key=galleryContentId item=galleryTitle}
										<option value="{$galleryContentId}">{$galleryTitle|escape}</option>
									{/foreach}
								</select>
								<input type="submit" class="btn btn-default" name="fAddTo" value="{tr}Also list in it{/tr}" />
								{formhelp note="Another collection that shows the film as well, such as Documentaries for a music film. Only the listing changes; the file stays where it is."}
							{/forminput}
						</div>
					{/legend}
				{/jstab}
				{/if}
			{/jstabs}

			<div class="form-group submit">
				<input type="submit" class="btn btn-default" name="fCancel" value="{tr}Cancel{/tr}" />
				<input type="submit" class="btn btn-primary" name="fSave" value="{tr}Save{/tr}" />
				<input type="submit" class="btn btn-secondary" name="fReloadMetadata" value="{tr}Reload Metadata{/tr}" />
				<input type="submit" class="btn btn-secondary" name="fReloadImages" value="{tr}Reload Images{/tr}" />
				<input type="submit" class="btn btn-secondary" name="fReloadFeaturettes" value="{tr}Reload Featurettes{/tr}" />
			</div>
		{/form}
	</div><!-- end .body -->
</div><!-- end .fisheye -->
{/strip}
