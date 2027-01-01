# Changelog

## 1.0.3

- The certificate of the language model and of web pages for "Create with AI" was not checked, so somebody between the servers could have
  read the key or changed the answers. A certificate that the server does not trust is refused now. Sites with a certificate authority
  of their own have to make it known to PHP with `curl.cainfo`.

## 1.0.2

- In separate groups, groups that are not made for activities ("Enable participation" switched off) no longer open the answers
  of their members to a teacher of the same group.
- Moodle 4.5: managers saw a message "parent does not exist" in the site administration, and the page for many activities was
  missing in their menu.
- Data requests now also find teachers who changed the settings of an activity or linked it to a blueprint.
- Changing the device during an exam: answers left on the first device could replace newer ones from the second.
- Handing in very early, before all questions had started, could leave questions without an answer. A second click on the
  button sent the attempt twice.
- A recording was lost when the connection or the login failed during its upload, and the learner read a technical message. It is
  now kept while the page is open and sent again, and the page says what to do.
- Answers that arrived damaged at the server were not sent again.
- Live rounds: on the phone a second tap looked as if the answer had changed, and the screen of the room stopped with a message
  when the connection failed at the end of the time.
- A restriction on the result of an essay or a recording never opened, whatever the grade was.
- The title of a help text and the search fields were cut at the "<" of texts such as "p<0.05".
- Daily questions stayed away when more than 120 old ones of finished courses were waiting.
- Blueprints: on a large site the search showed no activities although there were some that you may change.
- Converting slides or a video into questions listed the slides themselves as "Left out", and the name of a question with
  "p<0.05" was cut after "p".
- The help text of the setting "Active" was wrong.

## 1.0.1

- Pages that replace the H5P, such as "No attempts left" or "Safe Exam Browser needed", and error messages of the player could not
  be seen, because their frame had no height.
- Feedback for an essay or a recording was stored but not shown to the learner. It is now in the gradebook and in the grade report
  of the learner. To publish feedback from version 1.0.0, open the graded answer and save it again.
- After an answer in an embedded H5P or in an activity without a protected exam, the line above the H5P showed a missing text or
  "undefined of undefined points".
- Typed texts such as "p<0.05" were cut off at the "<" in feedback, rubrics, descriptions of pictures and names in live rounds.
- "Attempts left" is counted down at once after handing in.

## 1.0.0

First release.

- Exams: right answers stay on the server, other numbers for each learner, random questions from the content bank, exam mode,
  Safe Exam Browser, and answers that survive a lost connection
- Grades: one grade for all H5P in a Page, Book, Lesson or Label, grading of open answers with a rubric, help after a wrong
  answer, daily questions on the Dashboard
- Live rounds with phones, a QR code and a podium
- Video heatmap and replay of attempts
- Question bank to H5P and back, test sheets and answer keys as PDF, accessibility check
- Blueprints: one master for many activities, with new marking of old attempts
- Changes for many activities at once, and the colours of the site
- Drafts of questions and cards from your own material, with a language model you choose (off by default)
- Separate groups, data requests, backup and restore
