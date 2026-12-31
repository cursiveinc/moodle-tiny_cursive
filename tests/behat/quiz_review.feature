@editor @editor_tiny @tiny @tiny_cursive @javascript
Feature: Cursive results on the quiz review page
  In order to see how students wrote their quiz answers
  As a teacher
  I need the Cursive button on a question whether or not I may edit that question

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | C1     | quiz1    |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype | name    | questiontext         |
      | Test questions   | essay | Essay 1 | Describe the ocean.  |
      | Test questions   | essay | Essay 2 | Describe the desert. |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Essay 1  | 1    |
      | Essay 2  | 1    |
    And user "student1" has attempted "Quiz 1" with responses:
      | slot | response  |
      | 1    | It is wet |
      | 2    | It is dry |
    And the following Cursive submissions exist:
      | user     | module | activity | question |
      | student1 | quiz   | Quiz 1   | Essay 2  |
    And the following config values are set as admin:
      | notice_enabled | 0 | tiny_cursive |
    And Cursive is enabled for course "C1"

  Scenario: A teacher who may not edit questions can replay an answer
    Given the following "permission overrides" exist:
      | capability                | permission | role           | contextlevel | reference |
      | moodle/question:editall   | Prohibit   | editingteacher | System       |           |
      | moodle/question:editmine  | Prohibit   | editingteacher | System       |           |
    When I am on the "Quiz 1 > student1 > Attempt 1" "mod_quiz > Attempt review" page logged in as "teacher1"
    Then I should not see "Edit question"
    And "Replay" "button" should exist in the "Describe the desert." "question"
    And "Replay" "button" should not exist in the "Describe the ocean." "question"

  Scenario: A teacher who may edit questions can open Analytics
    Given Cursive has an API key
    When I am on the "Quiz 1 > student1 > Attempt 1" "mod_quiz > Attempt review" page logged in as "teacher1"
    And I click on "Analytics" "button" in the "Describe the desert." "question"
    Then ".modal.show table" "css_element" should exist
    And "Analytics" "button" should not exist in the "Describe the ocean." "question"
