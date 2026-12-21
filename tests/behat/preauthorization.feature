@quizaccess @quizaccess_presencial @mod_quiz @preauthorization
Feature: Preauthorize individual students to start quiz attempts
  As a quiz manager
  I need students to start without an in-person decision while Moodle keeps its native checks

  Background:
    Given the time is frozen at "2030-01-02 12:00:00"
    And the following "users" exist:
      | username    | firstname | lastname | email                   |
      | teacher1    | Teacher   | One      | teacher@example.com     |
      | student1    | Student   | One      | student@example.com     |
      | applicator1 | Operator  | One      | applicator@example.com  |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | teacher1 | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name       |
      | Course       | C1        | Test bank  |
    And the following "activities" exist:
      | activity | name   | course | idnumber | timeopen             | timeclose            | presencial_enabled |
      | quiz     | Quiz 1 | C1     | quiz1    | ## 1 January 2020 ## | ## 1 January 2099 ## | 1                  |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext |
      | Test bank        | truefalse | Q1   | Question 1   |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Q1       | 1    |

  @javascript
  Scenario: Teacher grants with the keyboard and the student starts with one click
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "teacher1"
    When I navigate to "Preauthorized students" in current page administration
    And I reach "Eligible students" "field" using only the keyboard
    And I press the down key
    And I reach "Preauthorize selected students" "button" using only the keyboard
    And I press the enter key
    Then I should see "Preauthorization granted."
    And I should see "Student One" in the ".presencial-preauthorization" "css_element"
    When I log out
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    Then I should see "You are preauthorized"
    And I should not see "Preauthorized students"
    When I press "Attempt quiz"
    Then I should see "Question 1"
    And I should not see "Waiting for in-person release"
    And the release request for attempt 1 of "Quiz 1" for "student1" should be consumed
    When I am on the "Quiz 1" "mod_quiz > View" page
    And I press "Continue your attempt"
    Then I should see "Question 1"

  @javascript
  Scenario: Revoking before the next click returns the student to waiting
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "teacher1"
    When I navigate to "Preauthorized students" in current page administration
    And I set the field "Eligible students" to "Student One"
    And I press "Preauthorize selected students"
    Then I should see "Preauthorization granted."
    When I press "Revoke preauthorization for Student One"
    Then I should see "Preauthorization revoked."
    When I log out
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    Then I should not see "You are preauthorized"
    And I should not see "Preauthorized students"
    When I press "Attempt quiz"
    Then I should see "Waiting for in-person release"
    And there should be no attempt for "Quiz 1" as "student1"

  @javascript
  Scenario: Password stays required and cancelling returns to authorized waiting
    Given the following "activities" exist:
      | activity | name          | course | quizpassword | presencial_enabled |
      | quiz     | Password quiz | C1     | secret       | 1                  |
    And quiz "Password quiz" contains the following questions:
      | question | page |
      | Q1       | 1    |
    And I am on the "Password quiz" "mod_quiz > View" page logged in as "teacher1"
    When I navigate to "Preauthorized students" in current page administration
    And I set the field "Eligible students" to "Student One"
    And I press "Preauthorize selected students"
    And I log out
    And I am on the "Password quiz" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    Then I should see "Quiz password"
    And there should be no attempt for "Password quiz" as "student1"
    When I press "Cancel"
    Then I should see "Your request was authorized"
    When I press "Start attempt"
    And I set the field "Quiz password" to "secret"
    And I press "Start attempt"
    Then I should see "Question 1"
    And the release request for attempt 1 of "Password quiz" for "student1" should be consumed

  Scenario: Native preflight cancellation returns to authorized waiting without JavaScript
    Given the following "activities" exist:
      | activity | name          | course | quizpassword | presencial_enabled |
      | quiz     | Password quiz | C1     | secret       | 1                  |
    And quiz "Password quiz" contains the following questions:
      | question | page |
      | Q1       | 1    |
    And I am on the "Password quiz" "mod_quiz > View" page logged in as "teacher1"
    When I navigate to "Preauthorized students" in current page administration
    And I set the field "Eligible students" to "Student One"
    And I press "Preauthorize selected students"
    And I log out
    And I am on the "Password quiz" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    Then I should see "Quiz password"
    And there should be no attempt for "Password quiz" as "student1"
    When I press "Cancel"
    Then I should see "Your request was authorized"
    When I press "Start attempt"
    And I set the field "Quiz password" to "secret"
    And I press "Start attempt"
    Then I should see "Question 1"
    And the release request for attempt 1 of "Password quiz" for "student1" should be consumed

  Scenario: An applicator cannot see the preauthorized student before the attempt starts
    Given the following "activities" exist:
      | activity | name          | course | quizpassword | presencial_enabled |
      | quiz     | Password quiz | C1     | secret       | 1                  |
    And quiz "Password quiz" contains the following questions:
      | question | page |
      | Q1       | 1    |
    And application account "applicator1" is delegated to the quizzes in course "C1"
    And I am on the "Password quiz" "mod_quiz > View" page logged in as "teacher1"
    And I navigate to "Preauthorized students" in current page administration
    And I set the field "Eligible students" to "Student One"
    And I press "Preauthorize selected students"
    And I log out
    And I am on the "Password quiz" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    Then I should see "Quiz password"
    And there should be no attempt for "Password quiz" as "student1"
    When I log out
    And I log in as "applicator1"
    And I follow "My applications" in the user menu
    And I click on "Open application" "link" in the "Password quiz" "table_row"
    Then I should see "There are no actionable requests."
    And I should not see "Student One"
    When I log out
    And I am on the "Password quiz" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I set the field "Quiz password" to "secret"
    And I press "Start attempt"
    Then I should see "Question 1"
    And the release request for attempt 1 of "Password quiz" for "student1" should be consumed

  Scenario: An enrolled applicator cannot manage preauthorizations
    Given application account "student1" is delegated to the quizzes in course "C1"
    And I am on the "quiz1" "Activity" page logged in as "student1"
    Then I should not see "Preauthorized students"
    When I try to open the preauthorized students page for "quiz1" without permission

  @javascript
  Scenario: The open waiting page hides the QR code when another tab applies preauthorization
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    When I press "Attempt quiz"
    And I remember the authorization QR URL
    And applicator "teacher1" authorizes the request for "Quiz 1" for "student1"
    And I wait for the release request poll "authorized"
    Then I should see "Present this QR code to the teacher or applicator."
    When teacher "teacher1" preauthorizes "student1" who requests "Quiz 1" again in another tab
    Then the waiting page should remain stable across the next status poll
    And I should see "Your request was authorized"
    And I should not see "Present this QR code to the teacher or applicator."
