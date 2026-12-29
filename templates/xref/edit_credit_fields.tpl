{* Fields for a credit row - see view_credit_item.tpl: the credited name, the contact it is linked to, its Wikidata id and a detail.
   $xid, when given, prefixes the element ids so several item forms can sit on one page (the add page). *}
{strip}
{assign var=xid value=$xid|default:''}
<div class="form-group">
	{formlabel label="Type"}
	{forminput}
		<p class="form-control-static">{$xrefInfo.template_title|escape}</p>
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Credited as" for="`$xid`xkey_ext"}
	{forminput}
		<input type="text" class="form-control input-small" name="xkey_ext" id="{$xid}xkey_ext" value="{$xrefInfo.xkey_ext|escape}" />
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Contact (content id)" for="`$xid`xref"}
	{forminput}
		<input type="number" min="0" class="form-control input-small" name="xref" id="{$xid}xref" value="{if $xrefInfo.xref > 0}{$xrefInfo.xref|escape}{/if}" />
		{formhelp note="The contact this person is linked to - leave empty for none."}
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Wikidata id" for="`$xid`xkey"}
	{forminput}
		<input type="text" class="form-control input-small" name="xkey" id="{$xid}xkey" maxlength="32" value="{$xrefInfo.xkey|escape}" />
		{formhelp note="e.g. Q42 - the contact's Wikidata item."}
	{/forminput}
</div>

<div class="form-group">
	{formlabel label="Detail" for="`$xid`edit"}
	{forminput}
		<textarea class="form-control" name="edit" id="{$xid}edit" rows="3">{$xrefInfo.data|escape}</textarea>
		<p class="help-block">{tr}For a season: the episode numbers this person appears in, as{/tr} <code>{literal}{"episodes":[1,2,3]}{/literal}</code></p>
	{/forminput}
</div>
{/strip}
