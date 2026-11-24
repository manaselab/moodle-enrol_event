@enrol @enrol_event @accessibility @javascript
Feature: Accessibility of the landing page and the form
  In order to let everybody register
  As a visitor
  I need the landing page and the registration form to be accessible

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

  Scenario: The landing page of a visitor meets accessibility standards
    When I am on the "ESC" "enrol_event > Landing" page
    Then the page should meet accessibility standards
    And the page should meet accessibility standards with "wcag131, wcag141, wcag143" extra tests

  Scenario: The registration form meets accessibility standards
    Given I log in as "student1"
    When I am on the "ESC" "enrol_event > Register" page
    Then the page should meet accessibility standards
    And the page should meet accessibility standards with "wcag131, wcag141, wcag143" extra tests
