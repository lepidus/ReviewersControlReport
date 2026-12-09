{if !is_null($row->getId())}
	{assign var=rowIdPrefix value="component-"|concat:$row->getGridId()}
	{assign var=rowId value=$rowIdPrefix|concat:"-row-":$row->getId()}
{else}
	{assign var=rowId value=""}
{/if}

{assign var="row_class" value="gridRow"}
{if $row->getActions(\PKP\controllers\grid\GridHandler::GRID_ACTION_POSITION_DEFAULT) || $row->hasReviews()}
	{assign var="row_class" value=$row_class|cat:' has_extras'}
{/if}

{assign var="row_id" value=$rowId|escape|replace:" ":"_"}

{if $row->hasReviews()}
{capture assign=loadingMessage}{translate key="common.loading"}{/capture}
{capture assign=failureMessage}{translate key="plugins.reports.reviewersControlReport.reviewsNotLoaded"}{/capture}
{capture assign=reviewsScript}
<script>
	$(function() {ldelim}
		var rowId = '{$row_id|escape:"javascript"}';
		var $row = $('#' + rowId);
		var $reviews = $();
		var isOpen = false;
		var isLoading = false;
		var isLoaded = false;

		function statusRow($content) {ldelim}
			return $('<tr class="reviewersControlReport__reviewsStatus"></tr>').append(
				$('<td></td>').attr('colspan', {$grid->getColumnsCount('indent')|intval}).append($content)
			);
		{rdelim}

		function loadingRow() {ldelim}
			return statusRow($('<div class="pkp_loading" role="status"></div>').append(
				'<span class="pkp_spinner"></span>',
				$('<span class="message"></span>').text('{$loadingMessage|escape:"javascript"}')
			));
		{rdelim}

		function failureRow() {ldelim}
			return statusRow($('<span role="alert"></span>').text('{$failureMessage|escape:"javascript"}'));
		{rdelim}

		function rowAbove() {ldelim}
			var $controlRow = $('#' + rowId + '-control-row');
			return $controlRow.length ? $controlRow : $row;
		{rdelim}

		function showInTheRow($newReviews) {ldelim}
			$reviews.remove();
			$reviews = $newReviews.attr('data-reviews-of', rowId);
			rowAbove().after($reviews);
			$reviews.toggle(isOpen);
		{rdelim}

		function followTheRow(observer) {ldelim}
			if (!$.contains(document.documentElement, $row[0])) {ldelim}
				$reviews.remove();
				observer.disconnect();
				return;
			{rdelim}
			var $rowAbove = rowAbove();
			if ($reviews.length && $reviews.first().prev()[0] !== $rowAbove[0]) {ldelim}
				$rowAbove.after($reviews);
			{rdelim}
		{rdelim}

		$('[data-reviews-of="' + rowId + '"]').remove();
		var rowsObserver = new MutationObserver(function() {ldelim}
			followTheRow(rowsObserver);
		{rdelim});
		rowsObserver.observe($row.parent()[0], {ldelim}childList: true{rdelim});
		$row.on('keydown', 'a.show_extras, a.hide_extras', function(event) {ldelim}
			if (event.which === 32) {ldelim}
				event.preventDefault();
				$(this).trigger('click');
			{rdelim}
		{rdelim});
		$row.on('click', 'a.show_extras, a.hide_extras', function() {ldelim}
			isOpen = !isOpen;
			$(this).attr('aria-expanded', isOpen ? 'true' : 'false');
			if (isLoaded || isLoading || !isOpen) {ldelim}
				$reviews.toggle(isOpen);
				return;
			{rdelim}
			isLoading = true;
			showInTheRow(loadingRow());
			$.get('{$row->getReviewsUrl()|escape:"javascript"}', null, null, 'json')
				.done(function(jsonData) {ldelim}
					isLoaded = Boolean(jsonData.status);
					showInTheRow(isLoaded ? $(jsonData.content).filter('tr') : failureRow());
				{rdelim})
				.fail(function() {ldelim}
					showInTheRow(failureRow());
				{rdelim})
				.always(function() {ldelim}
					isLoading = false;
				{rdelim});
		{rdelim});
	{rdelim});
</script>
{/capture}
{/if}

<tr {if $rowId}id="{$row_id}" {/if} class="{$row_class}">
	{foreach name=columnLoop from=$columns key=columnId item=column}
		{* @todo indent columns should be killed at their source *}
		{if $column->hasFlag('indent')}
			{continue}
		{/if}

		{assign var=col_class value=""}
		{if $column->hasFlag('firstColumn')}
			{assign var="col_class" value=$col_class|cat:'first_column'}
		{/if}

		{if $column->hasFlag('alignment')}
			{assign var="col_class" value=$col_class|cat:' pkp_helpers_text_'}
			{assign var="col_class" value=$col_class|cat:$column->getFlag('alignment')}
		{/if}

		<td{if $col_class} class="{$col_class}" {/if}>
			{if ($row->hasActions() || $row->hasReviews()) && $column->hasFlag('firstColumn')}
				{if $row->hasReviews() || $row->getActions(\PKP\controllers\grid\GridHandler::GRID_ACTION_POSITION_DEFAULT)}
					{if $row->hasReviews()}
						<a href="#" class="show_extras" role="button" aria-expanded="false">
							<span class="pkp_screen_reader">{translate key="plugins.reports.reviewersControlReport.showReviews" name=$row->getData()->getFullName()|escape}</span>
						</a>
					{else}
						<a href="#" class="show_extras">
							<span class="pkp_screen_reader">{translate key="grid.settings"}</span>
						</a>
					{/if}
				{/if}
				{$cells[$smarty.foreach.columnLoop.index]}
				{if $row->hasReviews()}{$reviewsScript}{/if}
				<div class="row_actions">
					{if $row->getActions(\PKP\controllers\grid\GridRow::GRID_ACTION_POSITION_ROW_LEFT)}
						{foreach from=$row->getActions(\PKP\controllers\grid\GridRow::GRID_ACTION_POSITION_ROW_LEFT) item=action}
							{include file="linkAction/linkAction.tpl" action=$action contextId=$rowId|replace:" ":"_"}
						{/foreach}
					{/if}
				</div>
			{else}
				{$cells[$smarty.foreach.columnLoop.index]}
			{/if}
		</td>
	{/foreach}
</tr>
{if $row->getActions(\PKP\controllers\grid\GridHandler::GRID_ACTION_POSITION_DEFAULT)}
	<tr id="{$rowId|escape|replace:" ":"_"}-control-row" class="row_controls">
		<td colspan="{$grid->getColumnsCount('indent')}">
			{if $row->getActions(\PKP\controllers\grid\GridHandler::GRID_ACTION_POSITION_DEFAULT)}
				{foreach from=$row->getActions(\PKP\controllers\grid\GridHandler::GRID_ACTION_POSITION_DEFAULT) item=action}
					<p class="pkpButton">
						{include file="linkAction/linkAction.tpl" action=$action contextId=$rowId|replace:" ":"_"}
					</p>
				{/foreach}
			{/if}
		</td>
	</tr>
{/if}
