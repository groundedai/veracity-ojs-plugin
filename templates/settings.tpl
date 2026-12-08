{**
 * templates/settings.tpl
 *
 * Copyright (c) 2024 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Settings form for the Veracity plugin.
 *}
<script>
	$(function() {ldelim}
		$('#veracitySettingsForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<form
	class="pkp_form"
	id="veracitySettingsForm"
	method="POST"
	action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}"
>
	{csrf}

	{fbvFormArea id="veracitySettingsFormArea"}
		{fbvFormSection label="plugins.generic.veracity.settings.apiKey" description="plugins.generic.veracity.settings.apiKeyDescription"}
			{fbvElement type="text" id="apiKey" value=$apiKey password=true}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons submitText="common.save"}
</form>
