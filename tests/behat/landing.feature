@enrol @enrol_event
Feature: Public landing page of an event
  In order to decide whether to attend
  As a visitor
  I need to see the event details without logging in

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

  Scenario: A visitor sees the event details without logging in
    When I am on the "ESC" "enrol_event > Landing" page
    Then I should see "European Student Card: Technical Development Forum"
    And I should see "Technical forum about the European Student Card."
    And I should see "December 2099"
    And I should see "10:30 - 12:00"
    And I should see "Online"
    And I should see "50 of 50 places left"
    And I should see "Open" in the ".enrol-event-landing__status" "css_element"
    And "Register" "link" should exist
    And I should see "The meeting link is shown to registered users."
    And I should not see "https://meet.example.com/esc"

  Scenario: The landing page offers calendar links
    When I am on the "ESC" "enrol_event > Landing" page
    Then "Download .ics file" "link" should exist
    And "Google Calendar" "link" should exist
    And "Outlook on the web" "link" should exist

  Scenario: A visitor is asked to log in when the landing page is for logged-in users only
    Given the following "courses" exist:
      | fullname           | shortname | category |
      | Members only event | MEM       | 0        |
    And the following "enrol_event > instances" exist:
      | course | timestart        | timeend          | visibility |
      | MEM    | 2099-12-01 10:30 | 2099-12-01 12:00 | loggedin   |
    When I am on the "MEM" "enrol_event > Landing" page
    Then I should see "Forgot password?"
    And I should not see "Members only event"
    And I set the field "Username" to "student1"
    And I set the field "Password" to "student1"
    And I press "Log in"
    And I should see "Members only event"
    And "Register" "link" should exist

  Scenario: A visitor is asked to log in when the site forces login
    Given the following config values are set as admin:
      | forcelogin | 1 |
    When I am on the "ESC" "enrol_event > Landing" page
    Then I should see "Forgot password?"
    And I should not see "50 of 50 places left"
    And I set the field "Username" to "student1"
    And I set the field "Password" to "student1"
    And I press "Log in"
    And I should see "50 of 50 places left"
