@quizaccess @quizaccess_presencial @mod_quiz @presencial_incidents
Feature: Monitor attempts in three columns and record operational incidents
  To supervise in-person exams end to end
  As an applicator or professor
  I need a three-column panel with search, column filters, incident recording, attempt finishing, and permanent history

  Background:
    Given the time is no longer frozen
    And the following "users" exist:
      | username    | firstname | lastname | email                   | idnumber |
      | student1    | Alice     | Alpha    | student1@example.com    | MAT-1001 |
      | student2    | Bruno     | Beta     | student2@example.com    | MAT-2002 |
      | student3    | Carla     | Gama     | student3@example.com    | MAT-3003 |
      | teacher1    | Teacher   | One      | teacher1@example.com    |          |
      | applicator1 | Operator  | One      | applicator1@example.com |          |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name      |
      | Course       | C1        | Test bank |
    And the following "activities" exist:
      | activity | name   | course | idnumber | timeopen             | timeclose            | presencial_enabled |
      | quiz     | Quiz 1 | C1     | quiz1    | ## 1 January 2020 ## | ## 1 January 2099 ## | 1                  |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext |
      | Test bank        | truefalse | Q1   | Question 1   |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Q1       | 1    |
    And application account "applicator1" is delegated to the quizzes in course "C1"

  @javascript
  Scenario: Applicator monitors three columns, searches students, filters columns, and records incidents without finishing
    # Student 1 starts an attempt and keeps it in progress.
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And applicator "applicator1" authorizes the request for "Quiz 1" for "student1"
    And I wait for the release request poll "authorized"
    And I press "Start attempt"
    And I log out
    # Student 2 starts and completes an attempt.
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as "student2"
    And I press "Attempt quiz"
    And applicator "applicator1" authorizes the request for "Quiz 1" for "student2"
    And I wait for the release request poll "authorized"
    And I press "Start attempt"
    And I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I log out
    # Student 3 has a pending request in Requested column.
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as "student3"
    And I press "Attempt quiz"
    And I log out
    When I log in as "applicator1"
    And I follow "My applications" in the user menu
    And I follow "Open panel"
    Then I should see "Carla Gama" in the ".presencial-column-requested" "css_element"
    And I should see "Alice Alpha" in the ".presencial-column-inprogress" "css_element"
    And I should see "Attempt 1" in the ".presencial-column-inprogress" "css_element"
    And I should see "Started" in the ".presencial-column-inprogress" "css_element"
    And I should see "Duration" in the ".presencial-column-inprogress" "css_element"
    And I should see "Bruno Beta" in the ".presencial-column-completed" "css_element"
    And I should see "Finished" in the ".presencial-column-completed" "css_element"
    And the operational identity should not link to student profiles
    # Search filters cards across columns.
    When I set the field "Search student" to "Alice"
    Then I should see "Alice Alpha" in the ".presencial-column-inprogress" "css_element"
    And I should not see "Bruno Beta" in the ".presencial-column-completed" "css_element"
    And I should not see "Carla Gama" in the ".presencial-column-requested" "css_element"
    When I set the field "Search student" to ""
    # Column filter focuses one column and can restore all columns.
    When I click on "[data-column-filter='inprogress']" "css_element"
    Then ".presencial-column-inprogress" "css_element" should be visible
    And ".presencial-column-completed" "css_element" should not be visible
    When I click on "[data-column-filter='all']" "css_element"
    Then ".presencial-column-completed" "css_element" should be visible
    # Record incident on in-progress attempt without finishing.
    When I open the incident modal for "Alice Alpha" in the "inprogress" column
    Then "[data-region='incident-modal']" "css_element" should be visible
    And "[data-action='request-finish-confirm']" "css_element" should be visible
    When I click on "[data-action='submit-incident']" "css_element"
    Then I should see "Enter a description for the incident." in the "[data-region='incident-modal']" "css_element"
    When I set the field "Incident description" to "Student talked during exam."
    And I click on "[data-action='submit-incident']" "css_element"
    Then I should see "Incident recorded." in the "[data-region='panel-feedback']" "css_element"
    And I should see "1 incident(s)" in the ".presencial-column-inprogress" "css_element"
    # Reopen modal to verify history is shown.
    When I open the incident modal for "Alice Alpha" in the "inprogress" column
    Then I should see "Student talked during exam." in the "[data-region='modal-history']" "css_element"
    When I press the escape key
    Then "[data-region='incident-modal']" "css_element" should not be visible
    # Completed attempt allows recording incident but hides finish option.
    When I open the incident modal for "Bruno Beta" in the "completed" column
    Then "[data-action='request-finish-confirm']" "css_element" should not be visible
    When I set the field "Incident description" to "Left scratch paper on desk."
    And I click on "[data-action='submit-incident']" "css_element"
    Then I should see "1 incident(s)" in the ".presencial-column-completed" "css_element"
    # Student 1 can still continue their attempt after a record-only incident.
    When I log out
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    Then "Continue your attempt" "button" should exist

  @javascript
  Scenario: Applicator confirms incident finish after cancelling once and student cannot continue
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And applicator "applicator1" authorizes the request for "Quiz 1" for "student1"
    And I wait for the release request poll "authorized"
    And I press "Start attempt"
    And I log out
    When I log in as "applicator1"
    And I follow "My applications" in the user menu
    And I follow "Open panel"
    And I open the incident modal for "Alice Alpha" in the "inprogress" column
    And I set the field "Incident description" to "Unauthorized smartphone on desk."
    And I click on "[data-action='request-finish-confirm']" "css_element"
    Then I should see "Finishing this attempt is irreversible." in the "[data-region='modal-confirm-step']" "css_element"
    # Cancel confirmation first: description is preserved and attempt stays in progress.
    When I click on "[data-action='cancel-finish-confirm']" "css_element"
    Then "[data-region='modal-confirm-step']" "css_element" should not be visible
    And the field "Incident description" matches value "Unauthorized smartphone on desk."
    # Confirm on the second try: attempt moves to Completed marked as Finished by incident.
    When I click on "[data-action='request-finish-confirm']" "css_element"
    And I click on "[data-action='confirm-finish-incident']" "css_element"
    Then I should see "Incident recorded and attempt finished." in the "[data-region='panel-feedback']" "css_element"
    And I should see "Alice Alpha" in the ".presencial-column-completed" "css_element"
    And ".presencial-column-completed .presencial-card-incident-finished" "css_element" should exist
    And I should not see "Alice Alpha" in the ".presencial-column-inprogress" "css_element"
    # Student cannot continue the finished attempt.
    When I log out
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    Then "Continue your attempt" "button" should not exist
    And I should see "Finished"

  @javascript
  Scenario: Professor views quiz incidents after closing and checks course Notes while non-managers are denied
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And applicator "applicator1" authorizes the request for "Quiz 1" for "student1"
    And I wait for the release request poll "authorized"
    And I press "Start attempt"
    And I log out
    And I log in as "applicator1"
    And I follow "My applications" in the user menu
    And I follow "Open panel"
    And I open the incident modal for "Alice Alpha" in the "inprogress" column
    And I set the field "Incident description" to "Caught consulting hidden sheet."
    And I click on "[data-action='request-finish-confirm']" "css_element"
    And I click on "[data-action='confirm-finish-incident']" "css_element"
    And I should see "Incident recorded and attempt finished." in the "[data-region='panel-feedback']" "css_element"
    And I log out
    And the general availability of "Quiz 1" has ended
    # Student does not see Incidents link and cannot access incidents.php.
    When I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    Then I should not see "Incidents"
    And accessing the incidents page for "Quiz 1" should be denied
    # Unenrolled applicator cannot access incidents.php either.
    When I log out
    And I log in as "applicator1"
    Then accessing the incidents page for "Quiz 1" should be denied
    # Professor accesses Incidents even after quiz closing and checks Notes.
    When I log out
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as "teacher1"
    And I navigate to "Incidents" in current page administration
    Then I should see "Alice Alpha" in the ".presencial-incidents-table" "css_element"
    And I should see "Operator One" in the ".presencial-incidents-table" "css_element"
    And I should see "Recorded and finished attempt" in the ".presencial-incidents-table" "css_element"
    And I should see "Caught consulting hidden sheet." in the ".presencial-incidents-table" "css_element"
    When I am on the "Course 1" "course" page
    And I navigate to "Participants" in current page administration
    And I follow "Alice Alpha"
    And I follow "Notes"
    Then I should see "Caught consulting hidden sheet."
    And I should see "Quiz 1"

  @javascript
  Scenario: Incident modal supports keyboard navigation, Escape closing, and focus restoration
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And applicator "applicator1" authorizes the request for "Quiz 1" for "student1"
    And I wait for the release request poll "authorized"
    And I press "Start attempt"
    And I log out
    When I log in as "applicator1"
    And I follow "My applications" in the user menu
    And I follow "Open panel"
    And I open the incident modal for "Alice Alpha" in the "inprogress" column
    Then the focused element is "#presencial-incident-description" "css_element"
    When I press the escape key
    Then "[data-region='incident-modal']" "css_element" should not be visible
    And the focused element is ".presencial-column-inprogress [data-action='open-incident-modal']" "css_element"

  @javascript
  Scenario: Student reviewing a normally finished attempt is not redirected away
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And applicator "applicator1" authorizes the request for "Quiz 1" for "student1"
    And I wait for the release request poll "authorized"
    And I press "Start attempt"
    When I press "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I wait "6" seconds
    Then I should see "Finish review"
    And I should not see "Your attempt on this quiz has been finished."

  @javascript
  Scenario: Revoking applicator access clears student data from the open panel on the next poll
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And applicator "applicator1" authorizes the request for "Quiz 1" for "student1"
    And I wait for the release request poll "authorized"
    And I press "Start attempt"
    And I log out
    When I log in as "applicator1"
    And I follow "My applications" in the user menu
    And I follow "Open panel"
    Then I should see "Alice Alpha" in the ".presencial-column-inprogress" "css_element"
    When the application delegation of "applicator1" for "Quiz 1" is revoked
    And I wait "6" seconds
    Then I should see "You do not currently have access to this application." in the "[data-region='panel-connection']" "css_element"
    And I should not see "Alice Alpha"
    And ".presencial-panel-columns" "css_element" should not be visible
