{* Sort out a show held twice - see show_clashes.php / FisheyeClash. *}
{strip}
<div class="admin liberty">
	<div class="header"><h1>{tr}Shows held twice{/tr}</h1></div>
	<div class="body">
		{if $result}
			{if $result.ok}
				<div class="alert alert-success">{tr}Done.{/tr}{if $result.removed} {$result.removed|@count} {tr}season(s) removed.{/tr}{/if}{if $result.retitled} {tr}Season now titled{/tr} "{$result.retitled|escape}".{/if}{if $result.moved} {$result.moved|@count} {tr}season(s) moved into the kept show - check below for any now clashing.{/tr}{/if}</div>
			{else}
				<div class="alert alert-danger">{$result.error|escape}</div>
			{/if}
		{/if}

		<h2>{tr}Seasons that are the same season{/tr} ({$seasonClashes|@count})</h2>
		<p>{tr}Two seasons of one show with the same season name (the show's own spelling may differ). Choose the one to keep: the other is removed with its episode rows (no file is touched) and the kept one takes the show's spelling. The suggested one has its folder on disk and the episode count nearest the files there.{/tr}</p>
		{foreach from=$seasonClashes item=clash}
			{foreach from=$clash.groups item=group}
				<h3><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_program.php?content_id={$clash.program.content_id}">{$clash.program.title|escape}</a></h3>
				{form legend="" action="{$smarty.const.FISHEYEMEDIA_PKG_URL}show_clashes.php"}
					<input type="hidden" name="program_id" value="{$clash.program.content_id}" />
					{foreach from=$group item=g}<input type="hidden" name="group[]" value="{$g.content_id}" />{/foreach}
					<table class="table table-condensed">
						<thead><tr><th>{tr}Season{/tr}</th><th>{tr}Folder{/tr}</th><th>{tr}Episodes{/tr}</th><th>{tr}On disk{/tr}</th><th></th></tr></thead>
						<tbody>
							{foreach from=$group item=s name=sg}
								<tr>
									<td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_season.php?content_id={$s.content_id}">{$s.title|escape}</a> ({$s.content_id})</td>
									<td>{$s.folder|escape}{if !$s.exists} <span class="text-danger">({tr}no such folder{/tr})</span>{/if}</td>
									<td>{$s.episodes}</td>
									<td>{if $s.exists}{$s.on_disk}{else}-{/if}</td>
									<td>
										<button type="submit" class="btn btn-sm {if $smarty.foreach.sg.first}btn-primary{else}btn-default{/if}" name="fKeepSeason" value="{$s.content_id}">{tr}Keep this one{/tr}</button>
									</td>
								</tr>
							{/foreach}
						</tbody>
					</table>
				{/form}
			{/foreach}
		{foreachelse}
			<div class="alert alert-success">{tr}No show holds the same season twice.{/tr}</div>
		{/foreach}

		<h2>{tr}Two shows with the same id{/tr} ({$programClashes|@count})</h2>
		<p>{tr}One show loaded under two names. Choose the one to keep: every season the other holds is moved into it first, the spare is then deleted, and any season now clashing shows up above. If the kept show's folder has a different name from its title, follow the rename afterwards.{/tr}</p>
		{foreach from=$programClashes item=clash}
			<h3>{foreach from=$clash.ids item=id name=ii}{$id|escape}{if !$smarty.foreach.ii.last}, {/if}{/foreach}</h3>
			<table class="table table-condensed">
				<thead><tr><th>{tr}Show{/tr}</th><th>{tr}Seasons{/tr}</th><th>{tr}Folder{/tr}</th><th></th></tr></thead>
				<tbody>
					{foreach from=$clash.programs item=p}
						<tr>
							<td><a href="{$smarty.const.FISHEYEMEDIA_PKG_URL}view_program.php?content_id={$p.content_id}">{$p.title|escape}</a> ({$p.content_id})</td>
							<td>{$p.seasons}</td>
							<td>{$p.folder|escape}{if $p.folder && !$p.folder_exists} <span class="text-danger">({tr}no such folder{/tr})</span>{/if}</td>
							<td>
								{foreach from=$clash.programs item=o}{if $o.content_id != $p.content_id}
									{form legend="" action="{$smarty.const.FISHEYEMEDIA_PKG_URL}show_clashes.php"}
										<input type="hidden" name="spare_id" value="{$o.content_id}" />
										<button type="submit" class="btn btn-sm btn-default" name="fKeepProgram" value="{$p.content_id}">{tr}Keep this one, merge{/tr} {$o.title|escape} {tr}into it{/tr}</button>
									{/form}
								{/if}{/foreach}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{foreachelse}
			<div class="alert alert-success">{tr}No two shows share an id.{/tr}</div>
		{/foreach}
	</div>
</div>
{/strip}
