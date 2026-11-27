<tr class="reviewersControlReport__reviewsHeader row_review-{$rowId}">
	<th scope="col" colspan="{$columnsCount-2}">{translate key="plugins.reports.reviewersControlReport.field.submissionTitle"}</th>
	<th scope="col" colspan="2">{translate key="plugins.reports.reviewersControlReport.field.dateCompleted"}</th>
</tr>
{foreach from=$reviews item=review}
	<tr class="reviewersControlReport__review row_review-{$rowId}">
		<td colspan="{$columnsCount-2}">{if $review.url}<a href="{$review.url|escape}">{$review.title|escape}</a>{else}{$review.title|escape}{/if}</td>
		<td colspan="2">{$review.dateCompleted|date_format:$dateFormatShort}</td>
	</tr>
{/foreach}
