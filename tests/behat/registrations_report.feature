@enrol @enrol_event
Feature: Registrations report
  In order to follow who comes to the event
  As a manager of the event
  I need to see the registrations, mark who attended and move people in from the waiting list

  Background:
    Given the following config values are set as admin:
      | enrol_plugins_enabled | manual,guest,self,cohort,event |
      | forcelogin            | 0                              |
    And the following "courses" exist:
      | fullname                                           | shortname | category |
      | European Student Card: Technical Development Forum | ESC       | 0        |
    And the following "enrol_event > instances" exist:
      | course | timestart        | timeend          | timezone      | modality | meetingurl                   | maxplaces | waitlist | summary                                          |
      | ESC    | 2099-12-01 10:30 | 2099-12-01 12:00 | Europe/Madrid | online   | https://meet.example.com/esc | 1         | 1        | Technical forum about the European Student Card. |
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

  Scenario: A manager sees the registrations and marks a user as attended
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
      | ESC      | student2 |
    When I am on the "ESC" "enrol_event > Registrations" page logged in as "teacher1"
    Then I should see "student1@example.com" in the "Student One" "table_row"
    And I should see "Registered" in the "Student One" "table_row"
    And I should see "student2@example.com" in the "Student Two" "table_row"
    And I click on "Mark as attended" "link" in the "Student One" "table_row"
    And I should see "Mark Student One as attended?"
    And I press "Confirm"
    And I should see "The attended mark of Student One was updated."
    And "Remove attended mark" "link" should exist in the "Student One" "table_row"

  Scenario: A manager promotes a waiting user from the report
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
      | ESC      | student2 |
    When I am on the "ESC" "enrol_event > Registrations" page logged in as "teacher1"
    Then I should see "On the waiting list" in the "Student Two" "table_row"
    And I click on "Move from the waiting list" "link" in the "Student Two" "table_row"
    And I press "Confirm"
    And I should see "Student Two was moved from the waiting list and enrolled."
    And I should not see "On the waiting list" in the "Student Two" "table_row"
