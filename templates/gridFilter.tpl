{**
 * plugins/generic/reviewersControlReport/templates/gridFilter.tpl
 *
 * Copyright (c) 2014 - 2023 Lepidus Tecnologia
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Filter of the reviewers grid: the search, the order and which reviewers to list.
 *}
<script>
	$(function() {ldelim}
		var $form = $('#reviewersGridFilter');
		var $headers = $form.closest('.pkp_controllers_grid').find('thead').first().find('th');
		var currentOrder = {$filterSelectionData|json_encode};

		$form.pkpHandler('$.pkp.controllers.form.ClientFormHandler', {ldelim} trackFormChanges: false {rdelim});

		$form.find('input[name="withCompletedReviewsOnly"]').on('change', function() {ldelim}
			$form.submit();
		{rdelim});

		$form.find('.reviewersControlReport__clearSearch').on('click', function() {ldelim}
			$form.find('input[name="search"]').val('');
			$form.submit();
		{rdelim});

		$.each({$filterData.sortableColumns|json_encode}, function(index, column) {ldelim}
			var $header = $headers.eq(column.headerIndex);
			var isCurrent = column.orderBy === currentOrder.orderBy;
			var $button = $('<button type="button" class="reviewersControlReport__sort"></button>').text($.trim($header.text()));

			if (isCurrent) {ldelim}
				$header.attr('aria-sort', currentOrder.orderDirection === 'asc' ? 'ascending' : 'descending');
				$button.addClass('reviewersControlReport__sort--' + currentOrder.orderDirection);
			{rdelim}

			$button.on('click', function() {ldelim}
				var direction = column.defaultDirection;
				if (isCurrent) {ldelim}
					direction = currentOrder.orderDirection === 'asc' ? 'desc' : 'asc';
				{rdelim}
				$form.find('input[name="orderBy"]').val(column.orderBy);
				$form.find('input[name="orderDirection"]').val(direction);
				$form.submit();
			{rdelim});

			$header.empty().append($button);
		{rdelim});
	{rdelim});
</script>
<form class="pkp_form filter reviewersControlReport__filter" id="reviewersGridFilter" action="{url router=\PKP\core\PKPApplication::ROUTE_COMPONENT component="plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridHandler" op="fetchGrid"}" method="post">
	{csrf}
	<input type="hidden" name="orderBy" value="{$filterSelectionData.orderBy|escape}">
	<input type="hidden" name="orderDirection" value="{$filterSelectionData.orderDirection|escape}">
	<input type="hidden" name="{$filterData.pageParamName|escape}" value="1">
	<label class="reviewersControlReport__searchLabel" for="reviewersGridSearch">{translate key="plugins.reports.reviewersControlReport.searchReviewers"}</label>
	<div class="reviewersControlReport__searchControls">
		<input type="search" class="field search" id="reviewersGridSearch" name="search" value="{$filterSelectionData.search|escape}">
		<button type="submit" class="pkp_button">{translate key="common.search"}</button>
		{if $filterSelectionData.search !== ''}
			<button type="button" class="pkp_button reviewersControlReport__clearSearch">{translate key="plugins.reports.reviewersControlReport.clearSearch"}</button>
		{/if}
	</div>
	<label class="reviewersControlReport__withCompletedReviewsOnly">
		<input type="checkbox" name="withCompletedReviewsOnly" value="1"{if $filterSelectionData.withCompletedReviewsOnly} checked{/if}>
		{translate key="plugins.reports.reviewersControlReport.withCompletedReviewsOnly"}
	</label>
</form>
