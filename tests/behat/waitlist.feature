@enrol @enrol_event
Feature: Waiting list of a full event
  In order to keep a place when the event is full
  As a user
  I need to join the waiting list and be enrolled when a place is freed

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

  Scenario: A user joins the waiting list of a full event
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
    And I log in as "student2"
    When I am on the "ESC" "enrol_event > Landing" page
    Then I should see "Full" in the ".enrol-event-landing__status" "css_element"
    And "Join the waiting list" "link" should exist
    And I click on "Join the waiting list" "link"
    And I should see "This event is full. If you register, you join the waiting list"
    And I set the field "Organisation" to "ESC Network"
    And I set the field "consent" to "1"
    And I press "Complete registration"
    And I should see "This event is full. You are on the waiting list"
    And I should see "On the waiting list" in the ".enrol-event-landing__status" "css_element"
    And I should see "You are on the waiting list. You will be enrolled automatically if a place becomes free."

  Scenario: A waiting user is promoted when a registered user cancels
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
      | ESC      | student2 |
    And I log in as "student2"
    And I am on the "ESC" "enrol_event > Landing" page
    And I should see "On the waiting list" in the ".enrol-event-landing__status" "css_element"
    And I log out
    When I log in as "student1"
    And I am on the "ESC" "enrol_event > Cancel" page
    And I press "Confirm cancellation"
    Then I should see "Your registration has been cancelled."
    And I log out
    And I log in as "student2"
    And I am on the "ESC" "enrol_event > Landing" page
    And I should see "Registered" in the ".enrol-event-landing__status" "css_element"
    And "Go to the course" "link" should exist

  Scenario: A full event without a waiting list refuses registrations
    Given the following "courses" exist:
      | fullname   | shortname | category |
      | Tiny event | TINY      | 0        |
    And the following "enrol_event > instances" exist:
      | course | timestart        | timeend          | maxplaces | waitlist |
      | TINY   | 2099-12-01 10:30 | 2099-12-01 12:00 | 1         | 0        |
    And the following "enrol_event > registrations" exist:
      | instance | user     |
      | TINY     | student1 |
    When I log in as "student2"
    And I am on the "TINY" "enrol_event > Register" page
    Then I should see "This event is full."
    And "Complete registration" "button" should not exist
