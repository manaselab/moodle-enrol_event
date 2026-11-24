@enrol @enrol_event
Feature: Managing registration questions
  In order to collect the information I need
  As a manager of the event
  I need to add, edit, delete and reorder the registration questions

  Background:
    Given the following config values are set as admin:
      | enrol_plugins_enabled | manual,guest,self,cohort,event |
      | forcelogin            | 0                              |
    And the following "courses" exist:
      | fullname                                           | shortname | category |
      | European Student Card: Technical Development Forum | ESC       | 0        |
    And the following "enrol_event > instances" exist:
      | course | timestart        | timeend          | timezone      | modality | meetingurl                   | maxplaces | waitlist | summary                                          |
      | ESC    | 2099-12-01 10:30 | 2099-12-01 12:00 | Europe/Madrid | online   | https://meet.example.com/esc | 50        | 1        | Technical forum about the European Student Card. |
    And the following "enrol_event > questions" exist:
      | instance | label        | qtype    | options                  | required |
      | ESC      | Organisation | text     |                          | 1        |
      | ESC      | Role         | select   | Student;Researcher;Staff | 0        |
      | ESC      | Comments     | textarea |                          | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
      | student3 | Student   | Three    | student3@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | ESC    | editingteacher |

  Scenario: A manager adds a question
    Given I am on the "ESC" "enrol_event > Questions" page logged in as "teacher1"
    When I click on "Add question" "button"
    And I set the following fields to these values:
      | id_label | Dietary requirements |
      | id_qtype | Short text           |
      | Required | 1                    |
    And I press "Add question"
    Then I should see "Question added."
    And I should see "Dietary requirements" in the "table" "css_element"

  Scenario: A manager edits a question
    Given I am on the "ESC" "enrol_event > Questions" page logged in as "teacher1"
    When I click on "Edit" "link" in the "Comments" "table_row"
    And I set the field "id_label" to "Any comment?"
    And I press "Save changes"
    Then I should see "Question updated."
    And I should see "Any comment?"
    And I should not see "Comments"

  Scenario: A manager deletes a question after confirming
    Given I am on the "ESC" "enrol_event > Questions" page logged in as "teacher1"
    When I click on "Delete" "link" in the "Comments" "table_row"
    Then I should see "Delete the question \"Comments\"?"
    And I press "Delete"
    And I should see "Question deleted."
    And I should not see "Comments" in the "table" "css_element"

  Scenario: A manager reorders the questions
    Given I am on the "ESC" "enrol_event > Questions" page logged in as "teacher1"
    And "Organisation" "table_row" should appear before "Role" "table_row"
    When I click on "Move down" "button" in the "Organisation" "table_row"
    Then "Role" "table_row" should appear before "Organisation" "table_row"
    And I log out
    And I log in as "student1"
    And I am on the "ESC" "enrol_event > Register" page
    And "Role" "text" should appear before "Organisation" "text"
