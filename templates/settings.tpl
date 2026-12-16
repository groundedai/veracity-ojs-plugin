{**
 * templates/settings.tpl
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Settings form for the Veracity plugin.
 *}
<script>
	$(function() {ldelim}
		$('#veracitySettingsForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<style>
	#veracitySettingsForm .veracityModeCards {ldelim}
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
		gap: 0.75rem;
		margin-top: 0.5rem;
	{rdelim}
	#veracitySettingsForm .veracityModeCard {ldelim}
		display: grid;
		grid-template-columns: auto 1fr;
		align-items: center;
		column-gap: 0.75rem;
		row-gap: 0.25rem;
		padding: 0.875rem 1rem;
		border: 1px solid #ccc;
		border-radius: 6px;
		background: #fff;
		cursor: pointer;
		transition: border-color 0.15s, box-shadow 0.15s, background-color 0.15s;
	{rdelim}
	#veracitySettingsForm .veracityModeCard:hover {ldelim}
		border-color: #006798;
	{rdelim}
	#veracitySettingsForm .veracityModeCard input[type="radio"] {ldelim}
		grid-column: 1;
		grid-row: 1 / span 2;
		align-self: center;
		width: 1rem;
		height: 1rem;
		margin: 0;
		accent-color: #006798;
	{rdelim}
	#veracitySettingsForm .veracityModeCard:has(input:checked) {ldelim}
		border-color: #006798;
		background: #f0f7fb;
		box-shadow: 0 0 0 1px #006798;
	{rdelim}
	#veracitySettingsForm .veracityModeCard:has(input:focus-visible) {ldelim}
		outline: 2px solid #006798;
		outline-offset: 2px;
	{rdelim}
	#veracitySettingsForm .veracityModeCard__title {ldelim}
		grid-column: 2;
		grid-row: 1;
		font-weight: 700;
		line-height: 1.4;
		color: rgba(0, 0, 0, 0.87);
	{rdelim}
	#veracitySettingsForm .veracityModeCard__text {ldelim}
		grid-column: 2;
		grid-row: 2;
		font-size: 0.875rem;
		font-weight: 400;
		line-height: 1.4;
		color: rgba(0, 0, 0, 0.6);
	{rdelim}
</style>

<form
	class="pkp_form"
	id="veracitySettingsForm"
	method="POST"
	action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}"
>
	{csrf}
	{include file="common/formErrors.tpl"}

	{fbvFormArea id="veracitySettingsFormArea"}
		{fbvFormSection label="plugins.generic.veracity.settings.apiKey" description="plugins.generic.veracity.settings.apiKeyDescription"}
			{fbvElement type="text" id="apiKey" value=$apiKey password=true}
		{/fbvFormSection}
		{fbvFormSection label="plugins.generic.veracity.settings.triggerMode" description="plugins.generic.veracity.settings.triggerModeDescription"}
			<div class="veracityModeCards" role="radiogroup" aria-label="{translate key="plugins.generic.veracity.settings.triggerMode"}">
				<label class="veracityModeCard" for="triggerModeAutomatic">
					<input type="radio" id="triggerModeAutomatic" name="triggerMode" value="{$triggerModeAutomatic|escape}"{if $triggerMode == $triggerModeAutomatic} checked{/if}>
					<span class="veracityModeCard__title">{translate key="plugins.generic.veracity.settings.triggerMode.automatic"}</span>
					<span class="veracityModeCard__text">{translate key="plugins.generic.veracity.settings.triggerMode.automaticDescription"}</span>
				</label>
				<label class="veracityModeCard" for="triggerModeManual">
					<input type="radio" id="triggerModeManual" name="triggerMode" value="{$triggerModeManual|escape}"{if $triggerMode == $triggerModeManual} checked{/if}>
					<span class="veracityModeCard__title">{translate key="plugins.generic.veracity.settings.triggerMode.manual"}</span>
					<span class="veracityModeCard__text">{translate key="plugins.generic.veracity.settings.triggerMode.manualDescription"}</span>
				</label>
			</div>
		{/fbvFormSection}
		{fbvFormSection label="plugins.generic.veracity.settings.yearlyQuota" description="plugins.generic.veracity.settings.yearlyQuotaDescription"}
			{fbvElement type="text" id="yearlyQuota" value=$yearlyQuota size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection label="plugins.generic.veracity.usage.title" description="plugins.generic.veracity.usage.description"}
			{if $usage.warning}
				<p class="veracityUsageWarning veracityUsageWarning--{$usage.warning.status|escape}">{$usage.warning.message|escape}</p>
			{/if}
			<p>
				{translate key="plugins.generic.veracity.usage.summary" thisYear=$usage.thisYear allTime=$usage.allTime}
				<a href="{$usageUrl|escape}">{translate key="plugins.generic.veracity.usage.viewDetails"}</a>
			</p>
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons submitText="common.save"}
</form>
