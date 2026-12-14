{**
 * plugins/generic/reviewersControlReport/templates/index_component.tpl
 *
 * Copyright (c) 2014 - 2023 Lepidus Tecnologia
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Reviewers control report page: the CSV generation form and the reviewers list.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
    <h1 class="app__pageHeading">
        {translate key="plugins.reports.reviewersControlReport.displayName"}
    </h1>

    {if $hiddenReviewsNotice}
        <div class="pkp_notification">
            {include file="controllers/notification/inPlaceNotificationContent.tpl" notificationId="reviewersControlReportHiddenReviews" notificationStyleClass="notifyWarning" notificationContents=$hiddenReviewsNotice|escape}
        </div>
    {/if}

    <div class="app__contentPanel reviewersControlReport__panel">
        <h2 class="text-2xl-bold">{translate key="plugins.reports.reviewersControlReport.generateReport"}</h2>
        <p>{translate key="plugins.reports.reviewersControlReport.generateReport.description"}</p>

        <form class="pkp_form" id="reviewersControlReportForm" method="post" action="">
            {csrf}
            {include file="common/formErrors.tpl"}

            {fbvFormArea id="reportTypeArea" title="plugins.reports.reviewersControlReport.reportType"}
                {fbvFormSection description="plugins.reports.reviewersControlReport.reportType.description"}
                    {fbvElement type="select" id="reportType" name="reportType" from=$reportTypes selected=$reportType size=$fbvStyles.size.MEDIUM translate=false}
                {/fbvFormSection}
            {/fbvFormArea}

            {fbvFormArea id="reportPeriodArea" title="plugins.reports.reviewersControlReport.dateCompletedInterval"}
                {fbvFormSection description="plugins.reports.reviewersControlReport.dateCompletedInterval.description"}
                    <div class="reviewersControlReport__period">
                        <div>
                            <label for="startDateInterval">{translate key="plugins.reports.reviewersControlReport.dateCompletedInterval.start"}</label>
                            <input type="date" class="field text" id="startDateInterval" name="startDateInterval" value="{$startDateInterval|escape}" />
                        </div>
                        <div>
                            <label for="endDateInterval">{translate key="plugins.reports.reviewersControlReport.dateCompletedInterval.end"}</label>
                            <input type="date" class="field text" id="endDateInterval" name="endDateInterval" value="{$endDateInterval|escape}" />
                        </div>
                    </div>
                {/fbvFormSection}
            {/fbvFormArea}

            {fbvFormArea id="generateReportArea" title="plugins.reports.reviewersControlReport.generateStep"}
                {fbvFormSection description="plugins.reports.reviewersControlReport.generateStep.description"}
                    <div class="reviewersControlReport__generate">
                        {fbvElement type="submit" class="pkp_button_primary submitFormButton" id="generateReport" name="submitFormButton" label="plugins.reports.reviewersControlReport.toCsv"}
                        <span class="pkp_spinner"></span>
                    </div>
                {/fbvFormSection}
            {/fbvFormArea}
        </form>
    </div>

    <div class="app__contentPanel reviewersControlReport__panel">
        <h2 class="text-2xl-bold">{translate key="plugins.reports.reviewersControlReport.reviewersList"}</h2>
        <p>{translate key="plugins.reports.reviewersControlReport.reviewersList.description"}</p>
        <p class="reviewersControlReport__note">{translate key="plugins.reports.reviewersControlReport.qualityAverage.description"}</p>

        {capture assign=reviewersUrl}{url router=PKP\core\PKPApplication::ROUTE_COMPONENT component="plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridHandler" op="fetchGrid" escape=false}{/capture}
        {load_url_in_div id="reviewersReportGridContainer" url=$reviewersUrl}
    </div>
{/block}
