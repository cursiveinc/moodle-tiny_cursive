@editor @editor_tiny @tiny @tiny_cursive @javascript
Feature: Removing an assignment submission when Cursive is enabled
  In order to start an assignment again
  As a student
  I need to remove my submission whether or not Cursive recorded any typing for it

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | course | name        | assignsubmission_onlinetext_enabled | submissiondrafts |
      | assign   | C1     | Test assign | 1                                   | 0                |
    And the following "mod_assign > submissions" exist:
      | assign      | user     | onlinetext    |
      | Test assign | student1 | My own words. |
    And the following config values are set as admin:
      | notice_enabled | 0 | tiny_cursive |
    And Cursive is enabled for course "C1"
    And Cursive has an API key

  Scenario: A submission without Cursive data can be removed
    Given I am on the "Test assign" "assign activity" page logged in as student1
    When I press "Remove submission"
    And I press "Continue"
    Then I should see "No submissions have been made yet"

  Scenario: A submission with Cursive data can be removed
    Given the following Cursive submissions exist:
      | user     | module | activity    |
      | student1 | assign | Test assign |
    And I am on the "Test assign" "assign activity" page logged in as student1
    When I press "Remove submission"
    And I press "Continue"
    Then I should see "No submissions have been made yet"
