@quizaccess @quizaccess_presencial @mod_quiz
Feature: Manter o fluxo nativo de tentativas quando a Liberação Presencial não estiver configurada
  Para realizar um questionário comum
  Como estudante
  Preciso que a regra de acesso Liberação Presencial permaneça inativa enquanto não estiver configurada

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | student1 | Estudante | Um       | student@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Curso 1  | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher1 | Professor | Um       | teacher@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name              |
      | Course       | C1        | Questões de teste |
    And the following "activities" exist:
      | activity | name           | intro                       | course | idnumber |
      | quiz     | Questionário 1 | Descrição do questionário 1 | C1     | quiz1    |
    And the following "questions" exist:
      | questioncategory  | qtype     | name | questiontext     |
      | Questões de teste | truefalse | VF1  | Primeira questão |
    And quiz "Questionário 1" contains the following questions:
      | question | page |
      | VF1      | 1    |

  Scenario: Iniciar uma tentativa normalmente
    Given I am on the "Questionário 1" "mod_quiz > View" page logged in as "student1"
    When I press "Attempt quiz"
    Then I should see "Primeira questão"

  Scenario: Professor habilita a Liberação Presencial com as datas do Questionário
    Given the following "activities" exist:
      | activity | name           | course | idnumber | timeopen             | timeclose            |
      | quiz     | Questionário 2 | C1     | quiz2    | ## 1 January 2030 ## | ## 2 January 2030 ## |
    And I am on the "quiz2" "Activity editing" page logged in as "teacher1"
    When I set the field "Enable in-person release" to "Yes"
    Then I should not see "Authorization period starts"
    And I should not see "Authorization period ends"
    When I press "Save and return to course"
    And I am on the "quiz2" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release | Yes                  |
      | Open the quiz            | ## 1 January 2030 ## |
      | Close the quiz           | ## 2 January 2030 ## |

  Scenario: Professor cria um Questionário com Liberação Presencial sem limites de disponibilidade
    Given I am on the "Curso 1" course page logged in as "teacher1"
    When I add a "quiz" activity to course "Curso 1" section 1
    And I set the following fields to these values:
      | Name                     | Questionário sem limites |
      | ID number                | quizunbounded            |
      | Enable in-person release | Yes                      |
    And I press "Save and return to course"
    And I am on the "quizunbounded" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release | Yes |

  Scenario: Professor habilita um Questionário fechado e altera suas datas
    Given the following "activities" exist:
      | activity | name                | course | idnumber    | timeopen                   | timeclose                  |
      | quiz     | Questionário fechado | C1     | quizclosed | ## 1 January 2020 08:00 ## | ## 1 January 2020 20:00 ## |
    And I am on the "quizclosed" "Activity editing" page logged in as "teacher1"
    When I set the field "Enable in-person release" to "Yes"
    And I press "Save and return to course"
    And I am on the "quizclosed" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release | Yes |
    When I set the field "Close the quiz" to "## 1 January 2030 18:00 ##"
    And I press "Save and return to course"
    And I am on the "quizclosed" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release | Yes                        |
      | Close the quiz           | ## 1 January 2030 18:00 ## |
    When I set the field "Enable in-person release" to "No"
    And I set the field "Close the quiz" to "## 1 January 2030 16:00 ##"
    And I press "Save and return to course"
    And I am on the "quizclosed" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release | No                         |
      | Close the quiz           | ## 1 January 2030 16:00 ## |
