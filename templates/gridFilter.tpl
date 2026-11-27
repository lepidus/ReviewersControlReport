{**
 * plugins/generic/reviewersControlReport/templates/gridFilter.tpl
 *
 * Copyright (c) 2014 - 2023 Lepidus Tecnologia
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Filter of the reviewers grid: the order of the reviewers.
 *}
<script>
	$(function() {ldelim}
		var $form = $('#reviewersGridFilter');
		var $headers = $form.closest('.pkp_controllers_grid').find('thead').first().find('th');
		var currentOrder = {$filterSelectionData|json_encode};

		$form.pkpHandler('$.pkp.controllers.form.ClientFormHandler', {ldelim} trackFormChanges: false {rdelim});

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
<form class="pkp_form filter" id="reviewersGridFilter" action="{url router=\PKP\core\PKPApplication::ROUTE_COMPONENT component="plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridHandler" op="fetchGrid"}" method="post">
	{csrf}
	<input type="hidden" name="orderBy" value="{$filterSelectionData.orderBy|escape}">
	<input type="hidden" name="orderDirection" value="{$filterSelectionData.orderDirection|escape}">
</form>
