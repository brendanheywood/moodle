@core @core_iplookup
Feature: IP address lookup in the context of a user and course
  In order to investigate where a user is connecting from
  As a user who can view the last IP of other users
  I need to follow IP links to a lookup page that respects the user and course context

  Background:
    Given the following config values are set as admin:
      | geoip2file | /var/www/main/public/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb |
    And the following "users" exist:
      | username | firstname | lastname | email                | lastip        |
      | student1 | Sam       | Student  | student1@example.com | 81.2.69.142   |
      | teacher1 | Tina      | Teacher  | teacher1@example.com | 89.160.20.112 |
      | manager1 | Mandy     | Manager  | manager1@example.com | 89.160.20.112 |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "system role assigns" exist:
      | user     | role    |
      | manager1 | manager |

  Scenario: The last IP link in a course profile does the lookup in the course context
    Given I am on the "student1" "user > profile" page logged in as "manager1"
    And I follow "Course 1"
    When I follow "81.2.69.142"
    Then I should see "IP address lookup"
    And I should see "London"
    And I should see "United Kingdom"
    And I should see "Sam Student"
    And I should see "Course 1"
    And "//a[@role='menuitem' or contains(@class, 'nav-link')][contains(@class, 'active')][normalize-space(.)='Participants']" "xpath_element" should exist

  Scenario: The last IP link in a site profile does the lookup in the user context
    Given I am on the "student1" "user > profile" page logged in as "manager1"
    And I should see "London, England, United Kingdom"
    When I follow "81.2.69.142"
    Then I should see "IP address lookup"
    And I should see "London"
    And I should see "Sam Student"
    And "Sam Student" "link" should exist in the ".breadcrumb" "css_element"
    And "a[href*='/iplookup/index.php'][href*='course=']" "css_element" should not exist

  Scenario: Users without permission to view the last IP do not get a link to the lookup
    Given I am on the "student1" "user > profile" page logged in as "teacher1"
    Then I should not see "Last IP address"
    And "a[href*='/iplookup/index.php']" "css_element" should not exist

  Scenario: The browser sessions report links the IP to the lookup in the user context
    Given I am on the "manager1" "user > profile" page logged in as "manager1"
    And I follow "Browser sessions"
    When I click on "a[href*='/iplookup/index.php']" "css_element"
    Then I should see "IP address lookup"
    And I should see "Mandy Manager"
