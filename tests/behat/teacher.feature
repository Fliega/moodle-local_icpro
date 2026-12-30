@local @local_icpro @javascript @_switch_iframe
Feature: Settings, live rounds and grading
  In order to use H5P for more than practice
  As a teacher
  I need to set it up, play it live and grade open answers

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
      | h5pactivity | BIO    | Essay: Smurf | essay    | h5p/tests/fixtures/basic_essay.h5p         |

  Scenario: A teacher switches the protection on in the settings of the activity
    Given I am on the "Exam: Cells" "h5pactivity activity editing" page logged in as teacher
    And I expand all fieldsets
    And I set the following fields to these values:
      | Keep answers on the server | 1                 |
      | Exam mode                  | Safe Exam Browser |
    When I press "Save and display"
    Then I should see "Enter at least one configuration key"
    And I set the field "Exam mode" to "Strict"
    And I press "Save and display"
    And I switch to "h5p-player" class iframe
    And I should see "Preview: your attempt is not graded"
    And I switch to the main frame
    And I am on the "Essay: Smurf" "h5pactivity activity editing" page
    And I expand all fieldsets
    And the field "Exam mode" matches value "Off"

  @accessibility
  Scenario: An essay is graded with a rubric
    Given the following "local_icpro > settings" exist:
      | activity | shield | manual |
      | essay    | 1      | 1      |
    # Firefox does not scroll the page for a button inside of a frame.
    And I change window size to "large"
    And I am on the "Essay: Smurf" "h5pactivity activity" page logged in as ada
    And I switch to "h5p-player" class iframe
    And I switch to "h5p-iframe" class iframe
    And I set the field with xpath "//textarea" to "A <b>smurf</b> & a cell"
    And I switch to the main frame
    And I switch to "h5p-player" class iframe
    And I press "Hand in"
    And I press "Yes, hand in"
    And I should see "A teacher will grade them."
    And I switch to the main frame
    When I am on the "Essay: Smurf" "h5pactivity activity" page logged in as teacher
    And I navigate to "Interactive Content Pro" in current page administration
    And I click on "Grading" "link" in the "region-main" "region"
    And I click on "Rubric" "text"
    And I set the field "Criteria" to "Language | hard to follow = 0 | clear = 4"
    And I press "Save rubric"
    Then I should see "A <b>smurf</b> & a cell"
    And I click on "clear" "radio" in the "Language" "fieldset"
    And I set the field "Feedback" to "Good, but p<0.05 is wrong"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I press "Save and show next"
    And I should see "Nothing to do here."
    And I am on the "Biology A & B" "grades > Grader report > View" page
    And the following should exist in the "user-grades" table:
      | -1-        | -5-    |
      | Ada O'Neil | 100.00 |
    And I am on the "BIO" "grades > User report > View" page logged in as "ada"
    And I should see "Good, but p<0.05 is wrong" in the "Essay: Smurf" "table_row"

  @accessibility
  Scenario: A live round begins with a number for the phones
    Given I am on the "Exam: Cells" "h5pactivity activity" page logged in as teacher
    And I navigate to "Interactive Content Pro" in current page administration
    And I follow "Live round"
    And I should see "Questions for the round: 1"
    When I press "Start a live round"
    Then I should see "Scan the code or open"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I press "Begin"
    And I should see "Correct one"
    And I should not see "Scan the code or open"

  @accessibility
  Scenario: A teacher converts an H5P into a quiz and checks accessibility
    Given I am on the "Biology A & B" course page logged in as teacher
    And I navigate to "Interactive Content Pro" in current page administration
    And I follow "Convert and print"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    When I press "Create a quiz"
    Then I should see "Questions copied: 1."
    And I am on "Biology A & B" course homepage
    And I navigate to "Interactive Content Pro" in current page administration
    And I follow "Accessibility"
    And I should see "Finds pictures without a description"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
