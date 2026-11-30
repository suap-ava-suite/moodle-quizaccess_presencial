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
      | teacher1 | Professor | Um      | teacher@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name              |
      | Course       | C1        | Questões de teste |
    And the following "activities" exist:
      | activity | name            | intro                       | course | idnumber |
      | quiz     | Questionário 1  | Descrição do questionário 1 | C1     | quiz1    |
    And the following "questions" exist:
      | questioncategory  | qtype     | name | questiontext    |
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
      | activity | name            | course | idnumber | timeopen              | timeclose             |
      | quiz     | Questionário 2  | C1     | quiz2    | ## 1 January 2030 ##  | ## 2 January 2030 ##  |
    And I am on the "quiz2" "Activity editing" page logged in as "teacher1"
    When I set the field "Enable in-person release" to "Yes"
    Then the following fields match these values:
      | Authorization period starts | ## 1 January 2030 ## |
      | Authorization period ends   | ## 2 January 2030 ## |
    And I press "Save and return to course"
    Then I should see "Questionário 2"

  Scenario: Professor cria o Questionário com a Liberação Presencial habilitada
    Given I am on the "Curso 1" course page logged in as "teacher1"
    When I add a "quiz" activity to course "Curso 1" section 1
    And I set the following fields to these values:
      | Name                       | Questionário 4            |
      | ID number                  | quiz4                     |
      | Open the quiz              | ## 1 January 2030 08:00 ## |
      | Close the quiz             | ## 2 January 2030 08:00 ## |
      | Enable in-person release   | Yes                       |
    And I press "Save and return to course"
    And I am on the "quiz4" "Activity editing" page
    Then the following fields match these values:
      | Authorization period starts | ## 1 January 2030 08:00 ## |
      | Authorization period ends   | ## 2 January 2030 08:00 ## |

  Scenario: Professor cria o Questionário preservando um período de autorização personalizado
    Given I am on the "Curso 1" course page logged in as "teacher1"
    When I add a "quiz" activity to course "Curso 1" section 1
    And I set the following fields to these values:
      | Name                       | Questionário 5             |
      | ID number                  | quiz5                      |
      | Open the quiz              | ## 1 January 2030 08:00 ## |
      | Close the quiz             | ## 2 January 2030 08:00 ## |
      | Enable in-person release   | Yes                        |
      | Authorization period starts | ## 1 January 2030 10:00 ## |
      | Authorization period ends   | ## 1 January 2030 20:00 ## |
    And I press "Save and return to course"
    And I am on the "quiz5" "Activity editing" page
    Then the following fields match these values:
      | Authorization period starts | ## 1 January 2030 10:00 ## |
      | Authorization period ends   | ## 1 January 2030 20:00 ## |

  Scenario: Professor salva uma edição não relacionada com período de autorização expirado
    Given the following "activities" exist:
      | activity | name                    | course | idnumber | timeopen             | timeclose            | presencial_enabled | presencial_timeopen       | presencial_timeclose      |
      | quiz     | Questionário expirado   | C1     | quizexpired | ## 1 January 2020 ## | ## 2 January 2020 ## | 1                  | ## 1 January 2020 08:00 ## | ## 1 January 2020 20:00 ## |
    And I am on the "quizexpired" "Activity editing" page logged in as "teacher1"
    When I set the field "Name" to "Questionário expirado renomeado"
    And I press "Save and return to course"
    Then I should see "Questionário expirado renomeado"

  Scenario: Professor precisa informar a abertura quando o Questionário não a possui
    Given the following "activities" exist:
      | activity | name            | course | idnumber |
      | quiz     | Questionário 3  | C1     | quiz3    |
    And I am on the "quiz3" "Activity editing" page logged in as "teacher1"
    When I set the field "Enable in-person release" to "Yes"
    And I press "Save and return to course"
    Then I should see "Set when the authorization period starts."
    And I should not see "Set when the authorization period ends."

  Scenario: Professor não reduz o fechamento depois de desabilitar a Liberação Presencial
    Given the following "activities" exist:
      | activity | name                         | course | idnumber | timeopen                    | timeclose                   |
      | quiz     | Questionário com período salvo | C1     | quizsaved | ## 1 January 2030 08:00 ## | ## 1 January 2030 22:00 ## |
    And I am on the "quizsaved" "Activity editing" page logged in as "teacher1"
    When I set the following fields to these values:
      | Enable in-person release   | Yes                       |
      | Authorization period starts | ## 1 January 2030 10:00 ## |
      | Authorization period ends   | ## 1 January 2030 20:00 ## |
    And I press "Save and return to course"
    Then I should see "Questionário com período salvo"
    When I am on the "quizsaved" "Activity editing" page
    And I set the field "Enable in-person release" to "No"
    And I press "Save and return to course"
    Then I should see "Questionário com período salvo"
    When I am on the "quizsaved" "Activity editing" page
    And I set the field "Close the quiz" to "## 1 January 2030 18:00 ##"
    And I press "Save and return to course"
    Then I should see "The authorization period must be contained within the quiz availability."
    When I am on the "quizsaved" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release   | No                        |
      | Close the quiz             | ## 1 January 2030 22:00 ## |
      | Authorization period starts | ## 1 January 2030 10:00 ## |
      | Authorization period ends   | ## 1 January 2030 20:00 ## |

  Scenario: Professor ajusta um período expirado desabilitado antes de reduzir o fechamento
    Given the following "activities" exist:
      | activity | name                                    | course | idnumber         | timeopen                    | timeclose                   | presencial_enabled | presencial_timeopen             | presencial_timeclose            |
      | quiz     | Questionário com período expirado salvo | C1     | quizexpiredsaved | ## 1 January 2020 08:00 ## | ## 1 January 2020 22:00 ## | 1                  | ## 1 January 2020 10:00 ## | ## 1 January 2020 20:00 ## |
    And I am on the "quizexpiredsaved" "Activity editing" page logged in as "teacher1"
    When I set the field "Enable in-person release" to "No"
    And I press "Save and return to course"
    Then I should see "Questionário com período expirado salvo"
    When I am on the "quizexpiredsaved" "Activity editing" page
    Then I should see "Authorization period starts"
    And I should see "Authorization period ends"
    When I set the following fields to these values:
      | Authorization period starts | ## 1 January 2020 10:00 ## |
      | Authorization period ends   | ## 1 January 2020 18:00 ## |
    And I press "Save and return to course"
    Then I should see "Questionário com período expirado salvo"
    When I am on the "quizexpiredsaved" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release    | No                        |
      | Authorization period starts | ## 1 January 2020 10:00 ## |
      | Authorization period ends   | ## 1 January 2020 18:00 ## |
    When I set the field "Close the quiz" to "## 1 January 2020 18:00 ##"
    And I press "Save and return to course"
    Then I should see "Questionário com período expirado salvo"
    When I am on the "quizexpiredsaved" "Activity editing" page
    Then the following fields match these values:
      | Enable in-person release    | No                        |
      | Close the quiz              | ## 1 January 2020 18:00 ## |
      | Authorization period starts | ## 1 January 2020 10:00 ## |
      | Authorization period ends   | ## 1 January 2020 18:00 ## |

  Scenario Outline: Professor não salva uma edição com período de autorização inválido
    Given the following "activities" exist:
      | activity | name                      | course | idnumber    | timeopen              | timeclose             | presencial_enabled | presencial_timeopen       | presencial_timeclose      |
      | quiz     | Questionário inválido     | C1     | quizinvalid | ## 1 January 2030 08:00 ## | ## 1 January 2030 22:00 ## | 1                  | ## 1 January 2030 10:00 ## | ## 1 January 2030 20:00 ## |
    And I am on the "quizinvalid" "Activity editing" page logged in as "teacher1"
    When I set the following fields to these values:
      | Authorization period starts | <start> |
      | Authorization period ends   | <end>   |
    And I press "Save and return to course"
    Then I should see "<error>"
    When I am on the "quizinvalid" "Activity editing" page
    Then the following fields match these values:
      | Authorization period starts | ## 1 January 2030 10:00 ## |
      | Authorization period ends   | ## 1 January 2030 20:00 ## |

    Examples:
      | start                         | end                           | error                                                            |
      | ## 1 January 2030 21:00 ##    | ## 1 January 2030 19:00 ##   | The authorization period must end after it starts.               |
      | ## 1 January 2030 10:00 ##    | ## 1 January 2030 23:00 ##   | The authorization period must be contained within the quiz availability. |
