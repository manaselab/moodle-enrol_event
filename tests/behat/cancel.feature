@enrol @enrol_event
Feature: Cancelling a registration
  In order to free my place
  As a registered user
  I need to log in and confirm before my registration is cancelled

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

  Scenario: Keeping the registration leaves it untouched
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
    And I log in as "student1"
    And I am on the "ESC" "enrol_event > Landing" page
    When I click on "Cancel my registration" "link"
    Then I should see "Do you want to cancel your registration?"
    And I press "Keep my registration"
    And I should see "Registered" in the ".enrol-event-landing__status" "css_element"
    And "Cancel my registration" "link" should exist

  Scenario: Confirming cancels the registration
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
    And I log in as "student1"
    And I am on the "ESC" "enrol_event > Landing" page
    When I click on "Cancel my registration" "link"
    And I press "Confirm cancellation"
    Then I should see "Your registration has been cancelled."
    And I should see "50 of 50 places left"
    And "Register" "link" should exist
    And "Cancel my registration" "link" should not exist

  Scenario: Opening the cancel page alone changes nothing
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
    And I log in as "student1"
    When I am on the "ESC" "enrol_event > Cancel" page
    And I am on the "ESC" "enrol_event > Landing" page
    Then I should see "49 of 50 places left"
    And "Cancel my registration" "link" should exist

  Scenario: A cancel link opened while logged out goes through login and the confirmation
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
    When I am on the "ESC" "enrol_event > Cancel" page
    Then I should see "Forgot password?"
    And I set the field "Username" to "student1"
    And I set the field "Password" to "student1"
    And I press "Log in"
    And I should see "Do you want to cancel your registration?"
    And I am on the "ESC" "enrol_event > Landing" page
    And I should see "49 of 50 places left"
    And I am on the "ESC" "enrol_event > Cancel" page
    And I press "Confirm cancellation"
    And I should see "Your registration has been cancelled."
    And I should see "50 of 50 places left"

  Scenario: Another user cannot cancel a registration that is not theirs
    Given the following "enrol_event > registrations" exist:
      | instance | user     |
      | ESC      | student1 |
    When I log in as "student2"
    And I am on the "ESC" "enrol_event > Cancel" page
    Then I should see "You are not registered for this event."
    And "Confirm cancellation" "button" should not exist
    And I log out
    And I log in as "student1"
    And I am on the "ESC" "enrol_event > Landing" page
    And I should see "49 of 50 places left"
