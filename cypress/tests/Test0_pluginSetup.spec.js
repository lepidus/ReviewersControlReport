import '../support/commands';

describe('Reviewers Control Report - Plugin enabling', function() {
	it('Enables the plugin', function() {
		cy.loginAsManager();
		cy.goToPluginsGrid();
		cy.route('POST', '**/grid/settings/plugins/settings-plugin-grid/enable*').as('pluginEnabled');

		cy.get('input[id^="select-cell-ReviewersControlReportPlugin-enabled"]').check();
		cy.wait('@pluginEnabled').its('status').should('eq', 200);
		cy.get('input[id^="select-cell-ReviewersControlReportPlugin-enabled"]').should('be.checked');
	});

	it('Publishes the report under Statistics > Reports', function() {
		cy.loginAsManager();
		cy.visit('index.php/publicknowledge/stats/reports');

		cy.contains('a', 'Reviewers Control Report').should('be.visible');
	});

	it('Adds a reviewer who has not completed any review', function() {
		cy.loginAsManager();
		cy.visit('index.php/publicknowledge/management/settings/access');
		cy.createUser({
			username: 'jdoe',
			givenName: 'Jhon',
			familyName: 'Doe',
			email: 'jdoe@example.com',
			country: 'Brazil',
			affiliation: 'Universidade Federal',
			roles: ['Reviewer']
		});
	});
});
