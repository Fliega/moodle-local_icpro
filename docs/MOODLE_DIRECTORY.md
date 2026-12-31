# Listing for the Moodle Marketplace

## Name

Interactive Content Pro for H5P: exams, grades, live quizzes

## Short summary

More from the H5P in Moodle 4.5 to 5.3: exams with answers on the server, grades for embedded H5P, rubric grading, live quizzes on phones, video heatmaps and a question bank converter. Your H5P content stays as it is.

## Description

A student who opens the developer tools of the browser during an H5P quiz can read the right answers. That is no fault of Moodle. H5P marks itself in the browser, so it has to bring the answers along. For practice this is fine. For a graded test it is not.

Interactive Content Pro adds what is missing to the H5P activity you already have in Moodle. It is for teachers who like H5P and would also like to use it for tests, for grades or in front of the class. There is no new activity. You find a new section in the settings of each H5P activity, and until you switch something on there, nothing changes.

**A test with ten questions**

Take a Question Set you have made before. Switch on "Keep answers on the server" and set the attempts to 1. Students now get the questions without the solutions and hand in once at the end. The server marks them. If the Wi-Fi fails, the answers wait in the browser and are sent later.

You can also give each student other numbers. Write {{a = rand(2, 9)}} in the question and {{a * 3}} as the answer.

**Which H5P can be protected?**

Multiple Choice, True/False, Fill in the Blanks, Drag and Drop, Drag the Words and Mark the Words, alone or in a Question Set or Column. Interactive Video and Course Presentation cannot. Moodle tells you when you save.

The server hides the answers, but it does not lock the computer. A strict exam mode asks for full screen and notes when somebody leaves the window. For a locked computer, use Safe Exam Browser. The plugin can require it, but I have not tried this with a real one yet, so test it before you count on it.

**Ten minutes left in the lesson**

Start a live round. The question is on the big screen, and students join on their phones with a QR code. If the time is 20 seconds, a right answer at once gives 1000 points, and after five seconds 875. The gradebook stays out of it.

**Other things teachers ask for**

- one grade for all H5P in a page, book, lesson or label
- essays and recordings marked with a rubric
- a picture of which parts of a video are watched again, and where people leave
- questions copied from the question bank to H5P, or back
- one master H5P for many courses

Grades for H5P inside a page come from the browser. Use them for practice only.

**Opening the next activity after a result**

This is done by a small extra plugin, availability_icpro. It adds "H5P milestone" to Restrict access, for example 80 percent in an exercise. It is optional and needs this plugin, so install local_icpro first.

**What has to be there already**

Only the H5P activity that comes with Moodle, mod_h5pactivity, and cron. The older plugin mod_hvp is something else and is not supported. If you update later, use maintenance mode and purge the caches afterwards. In the system status report, "Protected H5P exams" must then say OK. If you switch the plugin off or remove it, protected tests open as normal H5P again, with their answers.

In the Moodle app, protected activities do not open; the browser of the phone works. The makers of H5P have nothing to do with this plugin.

**What is recorded, and who gets it**

Single steps, such as clicks and changed answers, are recorded only if a teacher switches this on or uses an exam mode. They are deleted after 365 days unless you change that. Attempts and grades can be exported and deleted through Moodle. Teachers can have questions drafted by a language model if you set one up. It is off at first, and only their material is sent, never the answers of students.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Interactive Content Pro. Your H5P stays as it is. The rest goes around it: exam with answers on the server, grades for H5P on any page, live rounds with phones, video heatmap, rubric grading.
2. An H5P activity as an exam: a question about leaves, the note that answers are saved, and that leaving the window is recorded.
3. A live round on the projector: the question, four coloured answers, the time that is left and the number of answers received.
4. The same question on a learner's phone, with four large buttons to tap.
5. Marking a written answer: the list of learners who wait, the text of one of them, and a rubric for content and language.
6. How a film was watched: a bar for each second, with the parts that were repeated and the moment where someone left.

## Tags

H5P, exam, quiz, gradebook, live quiz, rubric, analytics, accessibility

## Links

- Source code: https://fliega.github.io/#plugin=moodle-local_icpro
- Documentation: https://github.com/Fliega/moodle-local_icpro#readme
- Issue tracker: https://github.com/Fliega/moodle-local_icpro/issues
