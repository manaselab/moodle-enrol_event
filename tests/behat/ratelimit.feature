@enrol @enrol_event
Feature: Registration rate limit
  In order to prevent abuse
  As an administrator
  I need registration changes to be limited per user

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

  Scenario: A user who changes the registration too often is asked to try later
    Given the following config values are set as admin:
      | ratelimituser | 1 | enrol_event |
    And I log in as "student1"
    And I am on the "ESC" "enrol_event > Register" page
    And I set the field "Organisation" to "ESC Network"
    And I set the field "consent" to "1"
    And I press "Complete registration"
    And I should see "You are registered for this event."
    When I am on the "ESC" "enrol_event > Cancel" page
    And I press "Confirm cancellation"
    Then I should see "Too many registration attempts. Try again later."
    And I am on the "ESC" "enrol_event > Landing" page
    And "Cancel my registration" "link" should exist
