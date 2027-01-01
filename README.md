# Systems-First AI: a Moodle activity plugin

![Systems-First AI. Drop a file. Get a complete lesson.](docs/brand/systems-first-ai-logo.png)

Teachers upload their own material. The plugin drafts a full lesson from it, and the teacher edits and approves the lesson before any student sees it.

**Moodle 4.4 · PHP · JavaScript · Ajax · Bootstrap · Mustache · Gemini API**

![Draft box where a teacher edits the lesson, reviews the quiz and games, and publishes](docs/images/teacher-review.png)

## What it does

**For teachers**
- Turns PDF, Word, PowerPoint, text and image files into a draft lesson, practice games and a ten-question quiz
- Adapts sections and assessment to the subject, such as English, mathematics or science
- Keeps every draft private until the teacher publishes it
- Lets teachers confirm or change any score the AI suggests
- Lets teachers limit quiz attempts and choose when correct answers appear

**For learners**
- Reading, listening, speaking and writing tasks, with text, image or recorded audio answers
- Practice games with instant feedback
- A progress page that shows every score and what to practise next

**For administrators**
- One grade per lesson in the Moodle gradebook
- Backup and restore, privacy export and deletion, and role-based permissions
- API keys stay on the server, with a daily limit on AI feedback for each learner

## Screenshots

These come from the [teacher manual](docs/AI-English-Lessons-Teacher-Manual.pdf), so they include its numbered notes.

| AI feedback, with the teacher in control | Practice game |
|---|---|
| ![A learner's answer with an AI score, and boxes where the teacher can change the score and feedback](docs/images/ai-feedback.png) | ![Matching vocabulary terms with their meanings](docs/images/practice-game.png) |

**Scores at a glance**

![Score cards for reading, listening, speaking, writing, quiz and practice games](docs/images/scores.png)

## How it is built

| Part | Approach |
|---|---|
| Interface | Mustache template, Bootstrap components, responsive CSS and AMD JavaScript modules |
| Updates without reloading | Ajax requests for answers, practice games, and lesson and audio progress |
| Accessibility | Keyboard focus styles, screen-reader labels, live status messages and reduced-motion support |
| Lesson generation | Staged requests with checks at each step, run directly or as Moodle background tasks |
| Data | Moodle database, File, Gradebook, Backup and Privacy APIs |

See [how the system works](docs/ARCHITECTURE.md) for the classes, database and workflows.

## Install

1. Download [`mod_aienglishlesson-0.9.0.zip`](dist/mod_aienglishlesson-0.9.0.zip).
2. In Moodle 4.4, go to **Site administration > Plugins > Install plugins** and upload the ZIP.
3. AI is off by default. To turn it on, add a provider and API key in the plugin settings.

## Status

Alpha, in active development. [Project status](docs/STATUS.md) lists what works, how it has been tested and what is left to do.

## More documentation

- [Teacher manual (PDF)](docs/AI-English-Lessons-Teacher-Manual.pdf)
- [Provider setup](docs/PROVIDER.md)
- [Local development and tests](docs/DEVELOPMENT.md)
- [Testing checklist](docs/TESTING.md)

## Author

Rhodas Demissew Tadesse · [Portfolio](https://rhodasdemissew.netlify.app/)

License: GNU GPL v3 or later. See [COPYING.txt](aienglishlesson/COPYING.txt).
