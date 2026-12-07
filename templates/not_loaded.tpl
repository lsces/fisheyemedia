{* What is on the disk but not loaded yet, for the TV shows - see not_loaded.php's own docblock. *}
{strip}
<div class="floaticon">{bithelp}</div>

<div class="admin liberty">
	<div class="header">
		<h1>{if $local}{tr}Local Videos not loaded yet{/tr}{else}{tr}TV not loaded yet{/tr}{/if}</h1>
	</div>

	<div class="body">
		<p>{tr}Checked{/tr} {$report.programs} {tr}shows and{/tr} {$report.seasonsChecked} {tr}registered seasons against the disk in{/tr} {$report.seconds} {tr}seconds. Nothing is changed here: each row links to the page that loads it.{/tr} <a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}show_clashes.php">{tr}Shows held twice{/tr}</a> | {if $local}<a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}not_loaded.php">{tr}TV not loaded yet{/tr}</a>{else}<a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}not_loaded.php?local=1">{tr}Local Videos not loaded yet{/tr}</a>{/if}</p>
		{if !$report.total}
			<div class="alert alert-success"><p>{tr}Everything on the disk is loaded.{/tr}</p></div>
		{/if}

		{if $report.renamed}
			<h2>{tr}Renamed on one side{/tr} ({$report.renamed|@count})</h2>
			<p>{tr}The folder and the show have the same name apart from punctuation or spacing (Plex ignores those). Follow the folder so the show finds its files again; nothing is loaded twice.{/tr}</p>
			<table class="table table-condensed">
				<thead><tr><th>{tr}Show{/tr}</th><th>{tr}Folder{/tr}</th><th></th></tr></thead>
				<tbody>
					{foreach from=$report.renamed item=row}
						<tr>
							<td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_program.php?content_id={$row.content_id}">{$row.title|escape}</a></td>
							<td>{$row.folder|escape}</td>
							<td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}relocate_show.php?content_id={$row.content_id}&amp;new_folder={$row.folder|escape:"url"}">{tr}Follow the rename{/tr}</a></td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{/if}

		{if $report.duplicates}
			<h2>{tr}The same show loaded twice{/tr} ({$report.duplicates|@count})</h2>
			<p>{tr}Two programs carry the same TMDB, TVDB or IMDb id: one show under two names. Keep the one with the history and remove the other (move its seasons first, as deleting a show deletes the seasons it holds).{/tr} <a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}show_clashes.php">{tr}Sort it out{/tr}</a></p>
			<table class="table table-condensed">
				<thead><tr><th>{tr}Id{/tr}</th><th>{tr}Programs{/tr}</th></tr></thead>
				<tbody>
					{foreach from=$report.duplicates item=row}
						<tr>
							<td>{foreach from=$row.ids item=id name=ii}{$id|escape}{if !$smarty.foreach.ii.last}, {/if}{/foreach}</td>
							<td>{foreach from=$row.programs item=p name=pp}<a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_program.php?content_id={$p.content_id}">{$p.title|escape}</a> ({$p.content_id}){if !$smarty.foreach.pp.last}, {/if}{/foreach}</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{/if}

		{if $report.shared}
			<h2>{tr}Seasons held by more than one show{/tr} ({$report.shared|@count})</h2>
			<p>{tr}A season belongs in one show. Deleting either show would delete it.{/tr} <a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}show_clashes.php">{tr}Sort it out{/tr}</a></p>
			<ul>
				{foreach from=$report.shared item=row}
					<li><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_season.php?content_id={$row.content_id}">{$row.title|escape}</a> ({$row.content_id})</li>
				{/foreach}
			</ul>
		{/if}

		{if $report.shows}
			<h2>{tr}Shows with no program{/tr} ({$report.shows|@count})</h2>
			<p>{if $local}{tr}A series folder under Local Videos with no program of that name, or one like it.{/tr}{else}{tr}A folder under TV Shows with no program of that name, or one like it.{/tr}{/if}
				<a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}load_program.php?from=not_loaded{if $local}&amp;local=1{/if}">{tr}Load Shows{/tr}</a></p>
			<table class="table table-condensed">
				<thead><tr><th>{tr}Folder{/tr}</th><th>{tr}Video files{/tr}</th></tr></thead>
				<tbody>
					{foreach from=$report.shows item=row}
						<tr><td>{$row.title|escape}</td><td>{$row.files}</td></tr>
					{/foreach}
				</tbody>
			</table>
		{/if}

		{if $report.seasons}
			<h2>{tr}Seasons not loaded{/tr} ({$report.seasons|@count})</h2>
			<table class="table table-condensed">
				<thead><tr><th>{tr}Show{/tr}</th><th>{tr}Season folder{/tr}</th><th>{tr}Video files{/tr}</th><th></th></tr></thead>
				<tbody>
					{foreach from=$report.seasons item=row}
						<tr>
							<td>{$row.show|escape}</td>
							<td>{$row.folder|escape}</td>
							<td>{$row.files}</td>
							<td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}load_program.php?from=not_loaded&amp;gallery_id={$row.gallery_id}">{tr}Load Seasons{/tr}</a></td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{/if}

		{if $report.episodes}
			<h2>{tr}Seasons with more episodes on the disk{/tr} ({$report.episodes|@count})</h2>
			<table class="table table-condensed">
				<thead><tr><th>{tr}Season{/tr}</th><th>{tr}On disk{/tr}</th><th>{tr}Registered{/tr}</th><th></th></tr></thead>
				<tbody>
					{foreach from=$report.episodes item=row}
						<tr>
							<td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_season.php?content_id={$row.content_id}">{$row.season|escape}</a></td>
							<td>{$row.on_disk}</td>
							<td>{$row.registered}</td>
							<td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}load_program.php?from=not_loaded&amp;gallery_id={$row.gallery_id}&amp;show={$row.show|escape:"url"}">{tr}Reload Episodes{/tr}</a></td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{/if}

		{if $report.noFolder}
			<h2>{tr}Programs with no folder{/tr} ({$report.noFolder|@count})</h2>
			<p>{tr}No folder under TV Shows has the program's exact title (a rename on one side only). Playing still works, but a later season load or episode reload will not find the show.{/tr}</p>
			<table class="table table-condensed">
				<thead><tr><th>{tr}Program{/tr}</th></tr></thead>
				<tbody>
					{foreach from=$report.noFolder item=row}
						<tr><td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_program.php?content_id={$row.content_id}">{$row.title|escape}</a></td></tr>
					{/foreach}
				</tbody>
			</table>
		{/if}
	</div>
</div>
{/strip}
