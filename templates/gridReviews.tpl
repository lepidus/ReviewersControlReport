<tr class="reviewersControlReport__reviewsHeader">
	<td role="columnheader" colspan="{$columnsCount-2}">{translate key="plugins.reports.reviewersControlReport.field.submissionTitle"}</td>
	<td role="columnheader" colspan="2">{translate key="plugins.reports.reviewersControlReport.field.dateCompleted"}</td>
</tr>
{foreach from=$reviews item=review}
	<tr class="reviewersControlReport__review">
		<td colspan="{$columnsCount-2}">{if $review.url}<a href="{$review.url|escape}">{$review.title|escape}</a>{else}{$review.title|escape}{/if}</td>
		<td colspan="2">{$review.dateCompleted|date_format:$dateFormatShort}</td>
	</tr>
{/foreach}
