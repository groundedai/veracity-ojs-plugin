{**
 * templates/usage.tpl
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Veracity usage page, in the Statistics menu.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<section class="veracityCheck">
		<header class="veracityCheck__header">
			<h1 class="veracityCheck__title">{translate key="plugins.generic.veracity.usage.title"}</h1>
		</header>
		<div class="veracityCheck__body">
			<p>{translate key="plugins.generic.veracity.usage.description"}</p>
			<dl class="veracityCheck__counts">
				<div class="veracityCheck__count">
					<dt>{translate key="plugins.generic.veracity.usage.thisYear"}</dt>
					<dd>{$usage.thisYear|escape}</dd>
				</div>
				<div class="veracityCheck__count">
					<dt>{translate key="plugins.generic.veracity.usage.allTime"}</dt>
					<dd>{$usage.allTime|escape}</dd>
				</div>
			</dl>
			<div class="veracityCheck__tableWrapper">
				<table class="veracityCheck__table">
					<thead>
						<tr>
							<th scope="col">{translate key="plugins.generic.veracity.usage.year"}</th>
							<th scope="col">{translate key="plugins.generic.veracity.usage.checksSent"}</th>
						</tr>
					</thead>
					<tbody>
						{foreach from=$usage.years key=year item=count}
							<tr>
								<th scope="row">{$year|escape}</th>
								<td>{$count|escape}</td>
							</tr>
						{/foreach}
					</tbody>
				</table>
			</div>
		</div>
	</section>
{/block}
