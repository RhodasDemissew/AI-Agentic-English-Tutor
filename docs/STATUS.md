# Project status

**Current release:** 0.9.0 (alpha), for Moodle 4.4. In active development.

## Working

- **Lesson generation** from teacher files, in staged requests, saved as a draft that only teachers can see
- **Teacher review**: edit the lesson, quiz, games and rubrics, then publish
- **Learner activities**: text, image and audio answers, practice games and a ten-question quiz
- **Quiz settings** for each lesson: how many attempts learners get and when correct answers appear
- **AI feedback** on answers, which teachers can confirm or change. It is off until an administrator turns it on
- **Gradebook**: lesson scores combine into one Moodle grade
- **Backup and restore**, privacy export and deletion, and role-based access

## How it has been tested

- PHPUnit tests cover grading, learner progress, lesson display and speaking recordings.
- Scripts in `dev/` check permissions, file uploads, publishing, retries, provider errors and database structure on a local Moodle 4.4.2 site.
- In January 2027, the 0.9.0 quiz settings were checked on the same local site, including the upgrade, the teacher and learner pages, and backup and restore.
- In November 2026, version 0.7 was used on a hosted Moodle site with a live AI provider to prepare lessons and score written and spoken answers. The [teacher manual](AI-English-Lessons-Teacher-Manual.pdf) shows screenshots from that site.

## Still to do

- Repeat the full test on a hosted site with the current release, including the new subject-aware lessons
- Independent security and accessibility reviews
- Load testing with many learners at the same time

Provider requirements and limits are described in [PROVIDER.md](PROVIDER.md).
