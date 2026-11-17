@core @core_reportbuilder @javascript
Feature: Report filters, sorting and pagination in the page URL
  In order to bookmark and share reports
  As an admin
  I need the report state to be kept in the page URL

  Background:
    Given the following "cohorts" exist:
      | name         | idnumber | description  |
      | Alpha cohort | C1       | Fruit        |
      | Beta cohort  | C2       | Vegetable    |
      | Gamma cohort | C3       | Fruit        |
    And I log in as "admin"

  Scenario: Filters in the URL are applied
    When I visit "/cohort/index.php?name~=Alpha"
    Then the following should exist in the "Cohorts" table:
      | Name         |
      | Alpha cohort |
    And the following should not exist in the "Cohorts" table:
      | Name         |
      | Beta cohort  |
      | Gamma cohort |

  Scenario: Exact and combined filters in the URL
    When I visit "/cohort/index.php?idnumber=C2"
    Then the following should exist in the "Cohorts" table:
      | Name        |
      | Beta cohort |
    And the following should not exist in the "Cohorts" table:
      | Name         |
      | Alpha cohort |
      | Gamma cohort |
    And I visit "/cohort/index.php?description=Fruit&name!~=Alpha"
    And the following should exist in the "Cohorts" table:
      | Name         |
      | Gamma cohort |
    And the following should not exist in the "Cohorts" table:
      | Name         |
      | Alpha cohort |
      | Beta cohort  |

  Scenario: Filters in the URL replace stored filters
    Given I visit "/cohort/index.php?name~=Alpha"
    When I visit "/cohort/index.php?idnumber=C2"
    Then the following should exist in the "Cohorts" table:
      | Name        |
      | Beta cohort |
    And the following should not exist in the "Cohorts" table:
      | Name         |
      | Alpha cohort |
      | Gamma cohort |

  Scenario: Stored filters are kept when the URL has no filters
    Given I visit "/cohort/index.php?name~=Alpha"
    When I visit "/cohort/index.php"
    Then the following should exist in the "Cohorts" table:
      | Name         |
      | Alpha cohort |
    And the following should not exist in the "Cohorts" table:
      | Name         |
      | Beta cohort  |
      | Gamma cohort |
    And the url should match "name~=Alpha"

  Scenario: Applying and resetting filters updates the URL
    Given I visit "/cohort/index.php"
    When I click on "Filters" "button"
    And I set the following fields in the "Name" "core_reportbuilder > Filter" to these values:
      | Name operator | Contains |
      | Name value    | Beta     |
    And I click on "Apply" "button" in the "[data-region='report-filters']" "css_element"
    Then the following should exist in the "Cohorts" table:
      | Name        |
      | Beta cohort |
    And the url should match "name~=Beta"
    And I click on "Reset all" "button" in the "[data-region='report-filters']" "css_element"
    And the following should exist in the "Cohorts" table:
      | Name         |
      | Alpha cohort |
    And the url should match "^((?!name~=Beta).)*$"

  Scenario: Browser history restores previous filters
    Given I visit "/cohort/index.php"
    And I click on "Filters" "button"
    And I set the following fields in the "Name" "core_reportbuilder > Filter" to these values:
      | Name operator | Contains |
      | Name value    | Beta     |
    And I click on "Apply" "button" in the "[data-region='report-filters']" "css_element"
    And the url should match "name~=Beta"
    When I press the "back" button in the browser
    Then the url should match "^((?!name~=Beta).)*$"
    And the following should exist in the "Cohorts" table:
      | Name         |
      | Alpha cohort |
      | Beta cohort  |

  Scenario: Sorting is written to the URL and applied from it
    Given I visit "/cohort/index.php"
    And "Alpha cohort" "text" should appear before "Gamma cohort" "text"
    When I click on "Name" "link" in the "Cohorts" "table"
    Then "Gamma cohort" "text" should appear before "Alpha cohort" "text"
    And the url should match "sort=-editablename"
    And I reload the page
    And "Gamma cohort" "text" should appear before "Alpha cohort" "text"
    And I visit "/cohort/index.php?sort=editablename"
    And "Alpha cohort" "text" should appear before "Gamma cohort" "text"
    And I visit "/cohort/index.php?sort=-editablename"
    And "Gamma cohort" "text" should appear before "Alpha cohort" "text"
