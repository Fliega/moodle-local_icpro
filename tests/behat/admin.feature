@local @local_icpro
Feature: Changes for many H5P activities
  In order to keep all H5P activities alike
  As an administrator
  I need to change several of them at once

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Miriam    | Vogt     |
      | ada      | Ada       | O'Neil   |
    And the following "courses" exist:
      | fullname      | shortname |
      | Biology A & B | BIO       |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | BIO    | editingteacher |
      | ada     | BIO    | student        |
    And the following "activities" exist:
      | activity    | course | name         | idnumber | packagefilepath                            |
      | h5pactivity | BIO    | Exam: Cells  | exam     | h5p/tests/fixtures/multiple-choice-2-6.h5p |

  @javascript @accessibility
  Scenario: An administrator changes the retry button of an activity
    Given I log in as "admin"
    And I navigate to "Plugins > Local plugins > Interactive Content Pro > Bulk changes for H5P" in site administration
    And I set the field "Search" in the "region-main" "region" to "Cells"
    And I click on "Search" "button" in the "region-main" "region"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    When I click on "Biology A & B: Exam: Cells" "checkbox"
    And I set the field "Retry button" to "Never show"
    And I press "Change chosen activities"
    Then I should see "Changed activities: 1"

  Scenario: Learners do not see the pages of teachers
    Given I am on the "Exam: Cells" "h5pactivity activity" page logged in as ada
    Then I should not see "Interactive Content Pro"
