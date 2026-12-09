import '../support/commands';

// The CSV is asserted as one whole string, never split or sliced: the plugin
// has no node_modules, so any array/string method Babel wants to polyfill
// (push, trim, match, padStart) breaks the bundling of the entire spec before
// a single test runs.
//
// The report is requested rather than downloaded by clicking: the Cypress 5.6
// that OJS 3.3 pins has no downloads folder, so a file saved by the browser
// cannot be read back.
describe('Reviewers Control Report - Report generation', function() {
	const reviewsHeader = '"Submission ID","Submission Title","Review Round",Reviewer,Email,Affiliation,"Date Assigned","Date Due","Date Completed",Recommendation,"Quality Rating"';
	const reviewersHeader = '"Quality Average","Completed Reviews","Reviewed Submissions (Titles)"';
	const reviewedSubmission = 'Developing efficacy beliefs in the classroom';

	beforeEach(function() {
		cy.loginAsManager();
		cy.goToReviewersControlReport();
	});

	it('Offers the report type and the review completion period', function() {
		cy.contains('h2', 'Generate CSV Report');
		cy.contains('legend', 'Report Type');
		cy.get('#reportType').within(() => {
			cy.contains('option', 'Report by reviewers (one row per reviewer)');
			cy.contains('option', 'Report by reviews (one row per review)');
		});

		cy.contains('legend', 'Review completion date range');
		cy.get('#startDateInterval').should('have.attr', 'type', 'date');
		cy.get('#endDateInterval').should('have.attr', 'type', 'date');

		cy.contains('legend', 'Download the spreadsheet');
		cy.contains('#generateReportArea', 'apply only to this spreadsheet');
		cy.get('#generateReportArea #generateReport').should('be.visible');

		cy.contains('h2', 'Reviewers');
		cy.get('#reviewersReportGridContainer').should('be.visible');
	});

	it('Generates the reviewers report with no date left inside the titles cell', function() {
		cy.get('#reportType').select('Report by reviewers (one row per reviewer)');
		cy.get('#reportType').should('have.value', 'reviewers');

		cy.requestReport('reviewers', '', '').then((response) => {
			expect(response.headers['content-type']).to.contain('text/comma-separated-values');
			expect(response.headers['content-disposition']).to.contain('reviewersControlReport-');
			expect(response.body).to.contain(reviewersHeader);
			// The completion date now has a column of its own, instead of
			// riding along inside the submission titles cell
			expect(response.body).not.to.contain('Completed:');
			// Each title comes after the ID of its submission
			cy.wrap(response.body).should('match', /\[\d+\] Developing efficacy beliefs in the classroom/);
		});
	});

	it('Generates the reviews report as a separate file', function() {
		cy.get('#reportType').select('Report by reviews (one row per review)');
		// The option label is what the user picks; the value is what the server reads
		cy.get('#reportType').should('have.value', 'reviews');

		cy.requestReport('reviews', '', '').then((response) => {
			expect(response.headers['content-type']).to.contain('text/comma-separated-values');
			expect(response.headers['content-disposition']).to.contain('reviewsControlReport-');
			expect(response.body).to.contain(reviewsHeader);
			expect(response.body).to.contain(reviewedSubmission);
		});
	});

	it('Gives each review a row whose dates sit in columns of their own', function() {
		cy.requestReport('reviews', '', '').then((response) => {
			// Date assigned, date due and date completed, one plain date each
			cy.wrap(response.body)
				.should('match', /\n[^\n]*,\d{4}-\d{2}-\d{2},\d{4}-\d{2}-\d{2},\d{4}-\d{2}-\d{2},[^,\n]*,[^,\n]*/);
		});
	});

	it('Leaves out reviews completed outside the chosen period', function() {
		cy.requestReport('reviews', '2000-01-01', '2000-12-31').then((response) => {
			expect(response.body).to.contain(reviewsHeader);
			expect(response.body).not.to.contain(reviewedSubmission);
		});
	});

	it('Keeps every reviewer listed when the period has no reviews, with empty totals', function() {
		cy.requestReport('reviewers', '2000-01-01', '2000-12-31').then((response) => {
			expect(response.body).to.contain(reviewersHeader);
			cy.wrap(response.body).should('match', /Paul Hudson[^\n]*,,,,\n/);
		});
	});

	it('Names the file after the report and the period', function() {
		cy.requestReport('reviews', '2026-01-01', '2026-03-31').then((response) => {
			expect(response.headers['content-disposition']).to.contain('reviewsControlReport-20260101-20260331.csv');
		});

		cy.requestReport('reviewers', '2026-01-01', '').then((response) => {
			expect(response.headers['content-disposition']).to.contain('reviewersControlReport-from-20260101.csv');
		});

		cy.requestReport('reviewers', '', '2026-03-31').then((response) => {
			expect(response.headers['content-disposition']).to.contain('reviewersControlReport-until-20260331.csv');
		});
	});

	it('Loads the reviews of a reviewer once, when the row is first expanded', function() {
		let reviewRequests = 0;
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').as('reviewerRow');
		cy.window().then((win) => {
			const get = win.$.get;
			cy.stub(win.$, 'get').callsFake(function(url) {
				if (url.indexOf('reviewers-grid/fetch-reviews') !== -1) {
					reviewRequests++;
				}
				return get.apply(this, arguments);
			});
		});
		cy.get('.reviewersControlReport__review').should('not.exist');

		cy.get('@reviewerRow').within(() => cy.get('a.show_extras, a.hide_extras').click());
		cy.contains('.reviewersControlReport__review', 'Developing efficacy beliefs').should('be.visible');

		cy.get('@reviewerRow').within(() => cy.get('a.show_extras, a.hide_extras').click());
		cy.contains('.reviewersControlReport__review', 'Developing efficacy beliefs').should('not.be.visible');

		cy.get('@reviewerRow').within(() => cy.get('a.show_extras, a.hide_extras').click());
		cy.contains('.reviewersControlReport__review', 'Developing efficacy beliefs').should('be.visible');
		cy.then(() => expect(reviewRequests).to.equal(1));
	});

	it('Opens the reviews of a reviewer with the space key', function() {
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').as('reviewerRow');

		cy.get('@reviewerRow').within(() => cy.get('a.show_extras').focus().trigger('keydown', {key: ' ', keyCode: 32, which: 32}));
		cy.contains('.reviewersControlReport__review', 'Developing efficacy beliefs').should('be.visible');
		cy.get('@reviewerRow').within(() => cy.get('a.hide_extras').should('have.attr', 'aria-expanded', 'true'));
	});

	it('Shows that the reviews of a reviewer are loading', function() {
		let pendingReviews;
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').as('reviewerRow');
		cy.window().then((win) => {
			const get = win.$.get;
			pendingReviews = win.$.Deferred();
			cy.stub(win.$, 'get').callsFake(function(url) {
				if (url.indexOf('reviewers-grid/fetch-reviews') !== -1) {
					return pendingReviews.promise();
				}
				return get.apply(this, arguments);
			});
		});

		cy.get('@reviewerRow').within(() => cy.get('a.show_extras').click());
		cy.contains('.reviewersControlReport__reviewsStatus', 'Loading').should('be.visible');
		cy.then(() => pendingReviews.resolve({status: true, content: '<tr class="reviewersControlReport__review"><td>Central do Brasil</td></tr>'}));
		cy.contains('.reviewersControlReport__review', 'Central do Brasil').should('be.visible');
		cy.get('.reviewersControlReport__reviewsStatus').should('not.exist');
	});

	it('Offers to load the reviews of a reviewer again when they fail to load', function() {
		let failsToLoad = true;
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').as('reviewerRow');
		cy.window().then((win) => {
			const get = win.$.get;
			cy.stub(win.$, 'get').callsFake(function(url) {
				if (failsToLoad && url.indexOf('reviewers-grid/fetch-reviews') !== -1) {
					failsToLoad = false;
					return win.$.Deferred().reject().promise();
				}
				return get.apply(this, arguments);
			});
		});

		cy.get('@reviewerRow').within(() => cy.get('a.show_extras').click());
		cy.contains('.reviewersControlReport__reviewsStatus', 'The reviews could not be loaded').should('be.visible');

		cy.get('@reviewerRow').within(() => cy.get('a.hide_extras').click());
		cy.get('.reviewersControlReport__reviewsStatus').should('not.be.visible');
		cy.get('@reviewerRow').within(() => cy.get('a.show_extras').click());
		cy.contains('.reviewersControlReport__review', 'Developing efficacy beliefs').should('be.visible');
		cy.get('.reviewersControlReport__reviewsStatus').should('not.exist');
	});

	it('Searches and sorts the reviewers', function() {
		cy.get('#reviewersGridFilter input[name="search"]').type('Hudson{enter}');
		cy.get('#reviewersReportGridContainer tr.gridRow').should('have.length', 1).and('contain', 'Paul Hudson');

		cy.get('#reviewersGridFilter input[name="search"]').clear().type('mailinator{enter}');
		cy.get('#reviewersReportGridContainer tr.gridRow').should('have.length', 4);
		cy.contains('#reviewersReportGridContainer th button', 'Completed Reviews').click();
		cy.contains('#reviewersReportGridContainer th', 'Completed Reviews').should('have.attr', 'aria-sort', 'descending');
		cy.get('#reviewersReportGridContainer tr.gridRow:first td:last').invoke('text').invoke('trim').should('equal', '2');
		cy.get('#reviewersGridFilter input[name="search"]').should('have.value', 'mailinator');

		cy.contains('#reviewersReportGridContainer th button', 'Completed Reviews').click();
		cy.contains('#reviewersReportGridContainer th', 'Completed Reviews').should('have.attr', 'aria-sort', 'ascending');
		cy.get('#reviewersReportGridContainer tr.gridRow:first td:last').invoke('text').invoke('trim').should('equal', '1');

		cy.contains('#reviewersGridFilter button', 'Clear search').click();
		cy.get('#reviewersGridFilter input[name="search"]').should('have.value', '');
		cy.get('#reviewersGridFilter button').contains('Clear search').should('not.exist');
	});

	it('Hides the reviewers without completed reviews on request', function() {
		cy.get('#reviewersReportGridContainer tr.gridRow').should('have.length', 5).and('contain', 'Jhon Doe');
		cy.contains('label', 'Hide reviewers without completed reviews').within(() => cy.get('input').check());
		cy.get('#reviewersReportGridContainer tr.gridRow').should('have.length', 4).and('not.contain', 'Jhon Doe');
		cy.get('#reviewersGridFilter input[name="withCompletedReviewsOnly"]').should('be.checked');
	});

	it('Keeps the search and the other reviewers working after a reviewer is edited', function() {
		cy.get('#reviewersGridFilter input[name="search"]').type('mailinator{enter}');
		cy.get('#reviewersReportGridContainer tr.gridRow').should('have.length', 4);
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').within(() => cy.get('a.show_extras').click());
		cy.get('#reviewersReportGridContainer tr.row_controls:visible').contains('a', 'Edit User').click();
		cy.get('#userDetailsForm button[id^=submitFormButton]').click();
		cy.get('.pkp_modal_panel').should('not.exist');

		cy.get('#reviewersGridFilter input[name="search"]').should('have.value', 'mailinator');
		cy.get('#reviewersReportGridContainer tr.gridRow').should('have.length', 4);
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Julie Janssen').within(() => cy.get('a.show_extras').click());
		cy.get('.reviewersControlReport__review').should('be.visible');
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').within(() => cy.get('a.show_extras').click());
		cy.get('.reviewersControlReport__reviewsHeader').should('have.length', 2);
	});

	it('Keeps the reviews another reviewer has open under that reviewer after a reviewer is edited', function() {
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Julie Janssen').within(() => cy.get('a.show_extras').click());
		cy.get('.reviewersControlReport__review:visible').should('have.length.greaterThan', 0);
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').within(() => cy.get('a.show_extras').click());
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Paul Hudson').next('tr.row_controls').contains('a', 'Edit User').click();
		cy.get('#userDetailsForm button[id^=submitFormButton]').click();
		cy.get('.pkp_modal_panel').should('not.exist');

		cy.get('#reviewersReportGridContainer tbody tr:visible').first().should('have.class', 'gridRow');
		cy.contains('#reviewersReportGridContainer tr.gridRow', 'Julie Janssen')
			.nextUntil('tr.gridRow', '.reviewersControlReport__review:visible')
			.should('have.length.greaterThan', 0);
	});

	it('Refuses a period that ends before it starts', function() {
		cy.get('#startDateInterval').type('2026-12-31');
		cy.get('#endDateInterval').type('2026-01-01');
		cy.get('#generateReport').click();

		cy.contains('The start date must not be later than the end date.').should('be.visible');
		cy.get('#reviewersControlReportForm').should('be.visible');
	});
});
