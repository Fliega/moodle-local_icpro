# Interactive Content Pro: reference

## Compatibility

| | |
| --- | --- |
| Component | `local_icpro` |
| Folder | `local/icpro` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as your Moodle version needs it |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Release | See the [changelog](../CHANGELOG.md) |
| Needs | The H5P activity that comes with Moodle |
| Optional | [`availability_icpro`](https://github.com/Fliega/moodle-availability_icpro) for Restrict access |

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
| Active | On | Off: H5P works as in plain Moodle. Activities with *Keep answers on the server* stay protected |
| Daily questions | On | Missed questions on the Dashboard |
| Keep recorded steps | 365 days | After this time, heatmap data, the integrity log and live rounds are deleted |
| Use everywhere, Main colour, Additional CSS | Off, empty | Colours of your school for H5P |
| Language model | Off | Address, key and model for "Create with AI", and the number of jobs for each person and day |
| Path to pdftotext | Empty | Reads PDF files better, if your server has this program |

If your language model runs on your own server or network, Moodle blocks it at first. Allow its address and port under
*Site administration > General > Security > HTTP security*.

With an address that begins with `https://`, the server has to trust the certificate of the language model. Otherwise nothing is sent, and
the teacher reads "SSL certificate problem". If your institution has a certificate authority of its own, set `curl.cainfo` in the
`php.ini` of the web server and of the command line to a file that holds the usual authorities and your own.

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
