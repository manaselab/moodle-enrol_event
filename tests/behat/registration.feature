@enrol @enrol_event
Feature: Registering for an event
  In order to attend an event
  As a user
  I need to register on the landing page in one step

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

  Scenario: A visitor logs in from the Register button and registers in one step
    Given I am on the "ESC" "enrol_event > Landing" page
    When I click on "Register" "link" in the ".enrol-event-landing__actions" "css_element"
    Then I should see "Forgot password?"
    And I set the field "Username" to "student1"
    And I set the field "Password" to "student1"
    And I press "Log in"
    And I should see "Student One"
    And I should see "student1@example.com"
    And "Complete registration" "button" should exist
    And I set the field "Organisation" to "ESC Network"
    And I set the field "Role" to "Student"
    And I set the field "Comments" to "Looking forward to it"
    And I set the field "consent" to "1"
    And I press "Complete registration"
    And I should see "You are registered for this event."
    And I am on the "ESC" "enrol_event > Landing" page
    And I should see "Registered" in the ".enrol-event-landing__status" "css_element"
    And I should see "49 of 50 places left"
    And "Cancel my registration" "link" should exist

  Scenario: A logged-in user sees the read-only name and email and registers
    Given I log in as "student1"
    When I am on the "ESC" "enrol_event > Register" page
    Then I should see "Student One"
    And I should see "student1@example.com"
    And I set the field "Organisation" to "ESC Network"
    And I set the field "consent" to "1"
    And I press "Complete registration"
    And I should see "You are registered for this event."

  Scenario: The consent is required
    Given I log in as "student1"
    And I am on the "ESC" "enrol_event > Register" page
    When I set the field "Organisation" to "ESC Network"
    And I press "Complete registration"
    Then I should see "You must accept the privacy notice to register."
    And I am on the "ESC" "enrol_event > Landing" page
    And I should see "50 of 50 places left"

  Scenario: A required question must be answered
    Given I log in as "student1"
    And I am on the "ESC" "enrol_event > Register" page
    When I set the field "consent" to "1"
    And I press "Complete registration"
    Then I should see "This question is required."
    And I set the field "Organisation" to "ESC Network"
    And I press "Complete registration"
    And I should see "You are registered for this event."

  Scenario: A user who is already registered does not see the form again
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
    When I log in as "student1"
    And I am on the "ESC" "enrol_event > Register" page
    Then I should see "You are already registered for this event."
    And "Complete registration" "button" should not exist
