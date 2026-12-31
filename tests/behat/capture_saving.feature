@editor @editor_tiny @tiny @tiny_cursive @javascript
Feature: Writing is recorded in full while Cursive is saving
  In order to have an accurate record of how I wrote my work
  As a student
  I need every key recorded, including the ones I press during a save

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
    And the following config values are set as admin:
      | notice_enabled | 0 | tiny_cursive |
      | syncinterval   | 3 | tiny_cursive |
    And Cursive is enabled for course "C1"

  Scenario: Assignment submitted during a save
    Given the following "activities" exist:
      | activity | course | name        | assignsubmission_onlinetext_enabled | submissiondrafts |
      | assign   | C1     | Test assign | 1                                   | 0                |
    And I am on the "Test assign" "assign activity" page logged in as student1
    And I press "Add submission"
    And Cursive saves take 4 seconds
    When I type "first part" in the Cursive editor and " and more" while it is saving
    And I press "Save changes"
    Then I should see "Submitted for grading"
    And Cursive should have recorded "first part and more" once for "student1"

  Scenario: Typing goes on after a save
    Given the following "activities" exist:
      | activity | course | name        | assignsubmission_onlinetext_enabled | submissiondrafts |
      | assign   | C1     | Test assign | 1                                   | 0                |
    And I am on the "Test assign" "assign activity" page logged in as student1
    And I press "Add submission"
    And Cursive saves take 2 seconds
    When I type "first part" in the Cursive editor and " and more" while it is saving
    And I wait "4" seconds
    And I press "Save changes"
    Then I should see "Submitted for grading"
    And Cursive should have recorded "first part and more" once for "student1"

  Scenario: A save that fails is repeated
    Given the following "activities" exist:
      | activity | course | name        | assignsubmission_onlinetext_enabled | submissiondrafts |
      | assign   | C1     | Test assign | 1                                   | 0                |
    And I am on the "Test assign" "assign activity" page logged in as student1
    And I press "Add submission"
    And Cursive saves take 2 seconds and the first one fails
    When I type "first part" in the Cursive editor and " and more" while it is saving
    And I wait "8" seconds
    And I press "Save changes"
    Then I should see "Submitted for grading"
    And Cursive should have recorded "first part and more" once for "student1"

  Scenario: Forum post submitted during a save
    Given the following "activities" exist:
      | activity | course | name       | type    |
      | forum    | C1     | Test forum | general |
    And the following "mod_forum > discussions" exist:
      | forum      | name  | subject | message |
      | Test forum | Topic | Topic   | Hello   |
    And I am on the "Test forum" "forum activity" page logged in as student1
    And I follow "Topic"
    And I follow "Reply"
    And Cursive saves take 4 seconds
    When I type "first part" in the Cursive editor and " and more" while it is saving
    And I press "Post to forum"
    Then I should see "first part and more"
    And Cursive should have recorded "first part and more" once for "student1"

  Scenario: Quiz page left during a save
    Given the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | C1     | quiz1    |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype | name    | questiontext        |
      | Test questions   | essay | Essay 1 | Describe the ocean. |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Essay 1  | 1    |
    And I am on the "Quiz 1" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    And Cursive saves take 4 seconds
    When I type "first part" in the Cursive editor and " and more" while it is saving
    And I press "Finish attempt ..."
    Then I should see "Answer saved"
    And Cursive should have recorded "first part and more" once for "student1"
