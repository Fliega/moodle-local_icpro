# Interactive Content Pro: more power for H5P in Moodle

**This plugin extends the H5P that is already in your Moodle.** It adds protected exams, grades for H5P on any page, grading
with a rubric, live quizzes on phones, video heatmaps, and a lot more.

You keep your H5P content and the normal H5P activity. There is no new activity to learn and nothing to move. Install it, open
the settings of an H5P activity, and switch on what you need.

| You have | You get |
| --- | --- |
| A Question Set | An exam whose answers stay on the server |
| H5P in a Page, Book, Lesson or Label | A grade in the gradebook |
| An Essay or an Audio Recorder | Grading with a rubric |
| Any quiz questions in H5P | A live quiz on the phones of the class |
| An Interactive Video | A heatmap that shows where people stop or watch again |

[![CI](https://github.com/Fliega/moodle-local_icpro/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-local_icpro/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-local_icpro?include_prereleases&label=release)](https://github.com/Fliega/moodle-local_icpro/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[What you get](#what-you-get) · [Installation](#installation) · [First steps](#first-steps) · [Good to know](#good-to-know) ·
[Changelog](CHANGELOG.md) · [Help](SUPPORT.md)

![A live round on the big screen: a question with four coloured answers and a clock](docs/screenshots/live_question.png)

## What you get

### Exams with H5P

Normal H5P sends the right answers to the browser. Anybody who knows how to open the browser tools can read them. With this
plugin the answers stay on the server, and the server gives the points.

- **Keep answers on the server.** Works with Multiple Choice, True/False, Fill in the Blanks, Drag and Drop, Drag the Words and
  Mark the Words, alone or inside a Question Set or a Column.
- **Other numbers for everybody.** Write `{{a = rand(2, 9)}}` and `{{a * 3}}` in your texts. Each learner gets other numbers, and
  the server knows the right result.
- **Exam mode.** Note when somebody leaves the window, or ask for full screen and block copy and paste. You can also ask for
  Safe Exam Browser.
- **Random questions.** Each attempt gets, for example, 15 of 100 questions from your content bank.
- **The network fails? No problem.** Answers stay in the browser and are sent when the connection is back.

![An exam: the answers are saved, and the learner sees that leaving the window is recorded](docs/screenshots/exam.png)

### Grades

- **H5P in a Page, Book, Lesson or Label.** One switch, and all H5P in the text give one grade together.
- **Grading by hand.** Essays, recordings and documentation tools wait for you in one place. Click the levels of your rubric,
  write a comment, go to the next one.
- **Help after a mistake.** Show a short text or another H5P right after a wrong answer.
- **Restrict access.** Open the next chapter when somebody has watched 85 % of the video or got a question right. This needs the
  small extra plugin [Restriction by H5P milestone](https://github.com/Fliega/moodle-availability_icpro).
- **Daily questions.** Learners see their missed questions again on the Dashboard, first soon and then after longer breaks.

![Grading an essay with a rubric: the answers on the left, the levels on the right](docs/screenshots/grading.png)

### Live rounds

Turn the questions of an H5P into a quiz for the whole room. You show a number and a QR code, learners join with their phone,
and fast right answers give more points. At the end there is a podium. The round does not change the gradebook.

![The answer on the big screen, with the votes and the best results](docs/screenshots/live.png)

### See what happens

- **Video heatmap.** See which part of a video people watch again and where they leave.
- **Replay of an attempt.** Look at an attempt step by step: clicks, changed answers, breaks, and lost connections.

![Heatmap of a video: many learners watched the part around 0:40 again](docs/screenshots/heatmap.png)

![Replay of an attempt with a time line](docs/screenshots/replay.png)

### Less work for you

- **Question bank to H5P, and back.** Make a Question Set or a Course Presentation from your questions, or a quiz from an H5P.
- **Print.** A test sheet as PDF, and an answer key for you.
- **Accessibility check.** Finds pictures without a description, text that is hard to read, and videos without captions. Colours
  can be fixed with one click.
- **Blueprints.** Change one master H5P, and all linked activities change too. Old attempts can be marked again, and nobody
  loses points.
- **Change many at once.** Administrators set buttons and colours for hundreds of H5P activities on one page.
- **Create with AI (optional, off by default).** Make questions and cards from a PDF, a text or a web page, with your own key or
  your own server. Drafts are only visible to you until you publish them.

## Compatibility

| | |
| --- | --- |
| Component | `local_icpro` |
| Folder | `local/icpro` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as your Moodle version needs it |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Release | 1.0.0 |
| Needs | The H5P activity that comes with Moodle |
| Optional | [`availability_icpro`](https://github.com/Fliega/moodle-availability_icpro) for Restrict access |

## Quality

Version 1.0.1, the row "Full course" from version 1.0.0:

| What | How much |
| --- | --- |
| Unit tests | 113 tests with 521 checks, on Moodle 4.5 and 5.3, each with PostgreSQL, MariaDB and MySQL 8.4 |
| Browser tests | 9 scenarios with 175 steps in Chrome and Firefox, on Moodle 4.5 and 5.3, with accessibility checks (WCAG 2.2 AA) |
| Full course | 300 learners. 285 exams of 40 questions handed in, 80 ms on average, 127 ms at most |
| Outage tests | No network, a server that does not answer, error 503, a lost answer and an ended login: nothing lost, nothing stored twice |
| Backup | The full course with all attempts, grades and steps, backed up and restored with the same numbers |

Not tested: a real Safe Exam Browser, the Moodle app, Safari, and the services of OpenAI and Google. "Create with AI"
was tried with a small model on an own computer. Tests cannot replace a trial on your own site.

You want to repeat the tests? The steps are in the [test plan](docs/TEST_PLAN.md).

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-local_icpro/releases).
2. Upload it under *Site administration > Plugins > Install plugins*. Or copy the folder to `local/icpro` (in Moodle 5.1 and
   later: `public/local/icpro`).
3. Open *Site administration > Notifications* and finish the installation.
4. Make sure that cron runs. Blueprints, drafts and cleaning up need it.

After that, nothing changes by itself. H5P activities work as before until a teacher switches something on.

**Before an update,** switch on maintenance mode, and purge all caches afterwards. Then look at *Site administration > Reports >
System status*: the line "Protected H5P exams" must say OK.

**If you remove the plugin,** your H5P activities, attempts and grades stay. Remove `availability_icpro` first. Protected
activities then open as normal H5P, so hide exams that are still in use.

## First steps

**A safe exam in one minute**

1. Add an H5P activity to your course and upload your H5P, as always.
2. In the settings, open the section *Interactive Content Pro*.
3. Switch on *Keep answers on the server*. If you like, choose an *Exam mode* and the number of attempts.
4. Save. Learners now answer all questions and hand in once at the end.

**A live round**

1. Open an H5P activity with Multiple Choice, True/False or Single Choice Set questions.
2. Choose *Interactive Content Pro > Live round* and start.
3. Learners scan the code or type the number. Click *Begin* when everybody is there.

**H5P on a page**

1. Put H5P in the text of a Page, Book, Lesson or Label with the H5P button of the editor.
2. In the settings, open *Interactive Content Pro* and switch on *Grade embedded H5P*.

The tools for converting, printing, checking and creating are in the course menu under *Interactive Content Pro*.

## Settings for administrators

Under *Site administration > Plugins > Local plugins > Interactive Content Pro*:

| Setting | Default | Meaning |
| --- | --- | --- |
| Active | On | Off: H5P works as in plain Moodle. Protected activities then send their right answers to the browser again |
| Daily questions | On | Missed questions on the Dashboard |
| Keep recorded steps | 365 days | After this time, heatmap data, the integrity log and live rounds are deleted |
| Use everywhere, Main colour, Additional CSS | Off, empty | Colours of your school for H5P |
| Language model | Off | Address, key and model for "Create with AI", and the number of jobs for each person and day |
| Path to pdftotext | Empty | Reads PDF files better, if your server has this program |

If your language model runs on your own server or network, Moodle blocks it at first. Allow its address and port under
*Site administration > General > Security > HTTP security*.

## Permissions

| Capability | Who has it at first | What for |
| --- | --- | --- |
| `local/icpro:configure` | Editing teacher, manager | Change the settings in an activity |
| `local/icpro:viewanalytics` | Teacher, editing teacher, manager | See heatmaps, the integrity log and replays |
| `local/icpro:grade` | Teacher, editing teacher, manager | Grade open answers |
| `local/icpro:hostlive` | Teacher, editing teacher, manager | Start live rounds |
| `local/icpro:joinlive` | Student, teachers, manager | Take part in live rounds |
| `local/icpro:convert` | Editing teacher, manager | Convert, print and check |
| `local/icpro:useai` | Editing teacher, manager | Create drafts with the language model |
| `local/icpro:manageblueprints` | Editing teacher, manager | Link activities to a master |
| `local/icpro:bulkmanage` | Manager | Change activities of the whole site |
| `local/icpro:recall` | Everybody with a login | Daily questions |

With separate groups, teachers see only the learners of their own groups.

## Privacy

- Steps such as clicks, changed answers and video use are stored only when a teacher switches on *Record steps for heatmap and
  replay*, or an exam mode. Please tell your learners about it.
- Learners read before a strict exam what is recorded.
- Moodle's tools for data requests work: data can be exported and deleted.
- Nothing leaves your server, with one exception: if you set up a language model, the material a teacher sends goes to that
  service. Learner answers are never sent.

## Good to know

We want you to know the limits before you use this in a real exam:

- **Try it first.** Run a small test with your own H5P and your own devices before an important exam.
- **A web page cannot lock a computer.** *Strict* exam mode makes cheating harder and writes a log. For a locked computer, use
  Safe Exam Browser. An entry in the log is a hint, not proof.
- **Not every content type can be protected.** Moodle tells you when you save. Interactive Video, Course Presentation and others
  still work as before, but their right answers go to the browser.
- **Grades of embedded H5P and watched video time come from the browser.** They are fine for practice, not for exams.
- **The Moodle app** cannot open protected activities. Learners use the browser on their phone.
- **"Watched" for Restrict access** counts only in the player of this plugin, that means when the activity records steps.
- **Points for open answers** are rounded to whole points.
- **The accessibility check** finds common problems, not all of them.
- **Generated questions can be wrong.** Please read them before you publish them.

## Questions and help

- Something does not work, or you have an idea: [SUPPORT.md](SUPPORT.md)
- You found a security problem: [SECURITY.md](SECURITY.md)
- You want to help: [CONTRIBUTING.md](CONTRIBUTING.md)
- What is new: [CHANGELOG.md](CHANGELOG.md)

H5P is a project of its own, see [h5p.org](https://h5p.org). This plugin is not made by the H5P team.

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or later](LICENSE).
Use at your own risk.
