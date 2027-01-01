@local @local_icpro @javascript @_switch_iframe
Feature: Exams and practice with H5P
  In order to trust the results of an H5P
  As a teacher
  I need the server to mark it and to see what happened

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

  @accessibility
  Scenario: A learner hands in an exam and the teacher reads the attempt
    Given the following "local_icpro > settings" exist:
      | activity | shield | telemetry | lockdown | maxattempts |
      | exam     | 1      | 1         | 1        | 1           |
    When I am on the "Exam: Cells" "h5pactivity activity" page logged in as ada
    And I switch to "h5p-player" class iframe
    Then I should see "Leaving this window is recorded."
    And I switch to "h5p-iframe" class iframe
    And I click on "Correct one" "text" in the ".h5p-question-content" "css_element"
    And I should not see "Check"
    And I switch to the main frame
    And I switch to "h5p-player" class iframe
    And I press "Hand in"
    And I press "Yes, hand in"
    And I should see "1 of 1 points"
    And I should not see "New attempt"
    And I should see "Attempts left: 0"
    And I switch to the main frame
    And I am on the "Exam: Cells" "h5pactivity activity" page
    And the frame of the H5P should have a height
    And I switch to "h5p-player" class iframe
    And I should see "No attempts left"
    And I switch to the main frame
    And I am on the "Exam: Cells" "h5pactivity activity" page logged in as teacher
    And I navigate to "Interactive Content Pro" in current page administration
    And I should see "Nobody has watched a video"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I follow "Ada O'Neil"
    And I click on "Answers that were handed in" "text"
    And I should see "1 / 1" in the "Correct one" "table_row"
    And I should see "Exam mode started" in the ".icpro-timeline" "css_element"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I am on the "Biology A & B" "grades > Grader report > View" page
    And the following should exist in the "user-grades" table:
      | -1-        | -4-    |
      | Ada O'Neil | 100.00 |

  Scenario: An answer is still there after the page was closed
    Given the following "local_icpro > settings" exist:
      | activity | shield | offline |
      | exam     | 1      | 1       |
    And I am on the "Exam: Cells" "h5pactivity activity" page logged in as ada
    And I switch to "h5p-player" class iframe
    And I switch to "h5p-iframe" class iframe
    And I click on "Wrong one" "text" in the ".h5p-question-content" "css_element"
    And I switch to the main frame
    And I switch to "h5p-player" class iframe
    And I should see "Answers saved"
    And I press "Hand in"
    And I press "Go back"
    And I switch to the main frame
    # Answers go to the server every few seconds.
    And I wait "20" seconds
    When I log out
    And I am on the "Exam: Cells" "h5pactivity activity" page logged in as ada
    And I switch to "h5p-player" class iframe
    And I switch to "h5p-iframe" class iframe
    Then ".h5p-answer[aria-checked='true']" "css_element" should exist
    And I should see "Wrong one" in the ".h5p-answer[aria-checked='true']" "css_element"
    And I switch to the main frame
    And I switch to "h5p-player" class iframe
    And I press "Hand in"
    And I press "Yes, hand in"
    And I should see "0 of 1 points"

  Scenario: Without a protected exam the content behaves as before and helps after a mistake
    Given the following "local_icpro > settings" exist:
      | activity | remediate |
      | exam     | 1         |
    And I am on the "Exam: Cells" "h5pactivity activity" page logged in as teacher
    And I navigate to "Interactive Content Pro" in current page administration
    And I follow "Help after mistakes"
    And I follow "Add material"
    And I set the following fields to these values:
      | Title | Cells: p<0.05 & more            |
      | Text  | A cell has p<0.05 of its water. |
    And I press "Save changes"
    And I should see "Cells: p<0.05 & more"
    When I am on the "Exam: Cells" "h5pactivity activity" page logged in as ada
    And I switch to "h5p-player" class iframe
    And I should not see "Hand in"
    And I switch to "h5p-iframe" class iframe
    And I click on "Wrong one" "text" in the ".h5p-question-content" "css_element"
    And I click on "Check" "button" in the ".h5p-question-buttons" "css_element"
    And I switch to the main frame
    And I switch to "h5p-player" class iframe
    Then I should see "Cells: p<0.05 & more"
    And I should see "A cell has p<0.05 of its water."
    And I wait until "Continue" "button" exists
    And I wait "6" seconds
    And I press "Continue"
    And I should not see "Cells: p<0.05 & more"

  @_switch_iframe
  Scenario: A question inside of a page gives a grade
    Given the following "activities" exist:
      | activity | course | name             | idnumber |
      | page     | BIO    | Reading: Tissues | reading  |
    And the following "local_icpro > embedded questions" exist:
      | activity |
      | reading  |
    When I am on the "Reading: Tissues" "page activity" page logged in as ada
    And I switch to "h5p-iframe" class iframe
    And I switch to "h5p-iframe" class iframe
    And I click on "Correct one" "text" in the ".h5p-question-content" "css_element"
    And I press "Check"
    And I switch to the main frame
    And I switch to "h5p-iframe" class iframe
    And I should see "Answers saved"
    And I should not see "undefined"
    And I switch to the main frame
    And I am on the "BIO" "grades > User report > View" page
    Then the following should exist in the "user-grade" table:
      | Grade item       | Grade |
      | Reading: Tissues | 20.00 |
