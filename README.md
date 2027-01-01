<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Interactive Content Pro. Your H5P stays as it is. The rest goes around it: exam with answers on the server, grades for H5P on any page, live rounds with phones, video heatmap, rubric grading."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-local_icpro/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md#first-steps"><img src="docs/images/button-start.svg" width="124" alt="First steps"></a>
<a href="docs/reference.md#good-to-know"><img src="docs/images/button-limits.svg" width="182" alt="Before a real exam"></a>
</p>

There is no new activity to learn and nothing to move. Install the plugin, open the settings of an H5P activity in Moodle, and
switch on what you need. Until then, nothing changes.

| You have | Switch it on and you get |
|---|---|
| a Question Set | an exam whose right answers stay on the server |
| H5P in a Page, Book, Lesson or Label | one grade in the gradebook |
| an Essay or an Audio Recorder | grading with your rubric |
| Multiple Choice or True/False | a live quiz on the phones of the class |
| an Interactive Video | a heatmap of the parts people repeat |

<img src="docs/screenshots/live_question.png" width="600" alt="A live round on the big screen: which pigment absorbs most light in a leaf, four coloured answers, 17 seconds left">

### Why "answers on the server" matters

Normal H5P sends the right answers to the browser, and anybody who knows the browser tools can read them. In a protected activity
the server keeps them and gives the points. Each learner can also get other numbers: write `{{a = rand(2, 9)}}` and `{{a * 3}}`
in your question.

> [!IMPORTANT]
> Six kinds of questions can be protected: Multiple Choice, True/False, Fill in the Blanks, Drag and Drop, Drag the Words and Mark
> the Words, alone or in a Question Set or Column. Interactive Video and Course Presentation cannot. No web page can lock a
> computer: for that, use Safe Exam Browser. Try your own exam on your own devices first.

<details>
<summary><b>Also in the box</b>: replay of an attempt, daily questions, printing, blueprints, drafts with AI</summary>

<br>

- Look at an attempt step by step, with changed answers, breaks and lost connections.
- Learners meet their missed questions again on the Dashboard. A wrong answer can open a short text or another H5P.
- Turn questions of the question bank into H5P, and back. Print a test sheet with its answer key.
- Change one master H5P, and all linked activities follow. Old attempts can be marked again, and nobody loses points.
- Check an H5P for missing picture descriptions, weak contrast and videos without captions.
- Drafts with a language model of your choice. This is off by default, and answers of learners are never sent.
- Open the next activity at 80 %, with the add-on [Restriction by H5P milestone](https://github.com/Fliega/moodle-availability_icpro).

</details>

**Install:** Moodle 4.5 to 5.3 with cron. Upload the [ZIP](https://github.com/Fliega/moodle-local_icpro/releases) under *Site
administration > Plugins > Install plugins*. Updating or removing it while exams are in use? Read
[this first](docs/reference.md#installation).

## Quality

<details>
<summary>164 unit tests, and 285 exams of 40 questions handed in, 127 ms at most. Not tried with a real Safe Exam Browser or Safari.</summary>

<br>

| What | How much (version 1.0.2; the rows marked * were measured with 1.0.0 or 1.0.1) |
|---|---|
| Unit tests | 164 tests with 864 checks, on Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 12 scenarios with 260 steps in Chrome, on Moodle 4.5 and 5.3, with accessibility checks (WCAG 2.2 AA) |
| JavaScript tests | 64 tests: exam, live round and recordings, also with a server that refuses, hangs or has ended the login |
| Full course * | 300 learners. 285 exams of 40 questions handed in, 80 ms on average, 127 ms at most |
| Outages * | No network, a server that does not answer, error 503, a lost answer and an ended login: nothing lost, nothing stored twice |
| Backup * | The full course with all attempts, grades and steps, backed up and restored with the same numbers |

Version 1.0.1 was also tried in Firefox and on MySQL 8.4. Not tested: a real Safe Exam Browser, the Moodle app, Safari, and the services of OpenAI and Google. Drafts with AI were tried
with a small model on an own computer. The [test plan](docs/TEST_PLAN.md) lets you repeat the tests on your own site.

</details>

---

[Settings, permissions, limits](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty. [H5P](https://h5p.org) is a project of its own; its team did not make this plugin.
