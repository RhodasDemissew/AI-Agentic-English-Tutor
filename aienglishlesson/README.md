# Systems-First AI 0.9.0

Moodle 4.4 activity with subject-aware lesson generation, teacher review, assessed strands, a ten-question quiz, practice games, audio when needed and one final gradebook item.

Install this ZIP over the existing plugin without uninstalling it, then complete Moodle's plugin upgrade. Existing published lessons retain their content and grading. New lessons adapt their sections and rubrics to the subject, and keep valid sections when the AI omits others.

## Teacher flow

1. Create or edit an activity. Add one to five source files: PDF, DOCX, PPTX, ODT, TXT, MD, CSV, HTML/HTM, PNG, JPEG or WebP. A page range applies only to one PDF.
2. Set the grade or age band. The new activity duration defaults to 60 minutes. Under **Quiz**, choose how many quiz attempts each learner gets and when correct answers appear.
3. Generate the lesson. Direct mode runs staged browser requests; keep the preparation page open while the lesson and ten-question quiz are prepared. Background mode requires Moodle cron.
4. Review the draft, its ten distinct quiz questions and the generated audio. Generated speech starts automatically when configured. Failed audio sections can be retried or replaced with uploaded MP3/WAV.
5. Publish the approved draft. Learners can submit responses and take the same ten-question quiz as many times as the activity allows. The latest completed quiz attempt counts.

## Quiz settings

| Setting | Choices | Default |
| --- | --- | --- |
| Quiz attempts allowed | Unlimited, 1, 2 or 3 | Unlimited |
| Show correct answers | After every attempt, or after the last attempt | After every attempt |

- The limit applies to each learner and each published lesson version. Publishing a newly generated version starts a new count. Republishing an earlier version, even after editing its questions, keeps the attempts already made on it.
- With "After the last attempt", learners see only their score until they have used every attempt. The choice is available only when attempts are limited, because unlimited attempts have no last one.
- Changes apply at once. Lowering the limit below the attempts a learner has already used ends their retakes and keeps their latest score. Raising it lets learners who have already seen the correct answers try again, so set the limit before learners start.
- Editing teachers and managers always see the correct answers. Non-editing teachers see the quiz as learners do.

## Grading

Each activity has one Moodle gradebook item, scored from 0 to 100. The final grade combines up to three parts:

- **Skills:** the plain average of the learner's latest score in every assessed strand. English uses Reading, Listening, Speaking and Writing; other subjects use their own strands.
- **Quiz:** the percentage of questions answered correctly in the latest completed attempt.
- **Practice games:** the percentage of games answered fully correctly in the latest completed attempt.

| Lesson contains | Skills | Quiz | Games |
| --- | --- | --- | --- |
| Quiz and games | 40% | 30% | 30% |
| Quiz only | 50% | 50% | - |
| Games only | about 57% | - | about 43% |
| Neither | 100% | - | - |

For example, a Skills average of 80, a quiz score of 70 and a games score of 80 give 0.4 x 80 + 0.3 x 70 + 0.3 x 80 = 77.

The grade is sent to the gradebook automatically once every part the lesson contains has a score. Until then nothing new is sent, and a grade from an earlier attempt or lesson version remains. The latest attempt counts, not the best one, so a retake can lower the grade. A locked gradebook grade is not overwritten.

AI evaluation scores only the Skills answers; the quiz and games are marked by the plugin without AI. Teachers can review and change skill scores, and a teacher's score replaces the AI score for that attempt. AI scores count without approval, except in practical strands such as lab or performance work, which need a teacher's score. When AI evaluation is off, teachers score every Skills answer. Export grades through Moodle's gradebook.

Answer evaluation is disabled by default in administrator settings. It works only when Gemini is also the selected lesson provider. When enabled, learner responses and media are sent to the configured Gemini provider for feedback; credentials remain server-side. Provider eligibility and quota requirements still apply.

Source files, answer keys and draft content are teacher-only. Student quiz pages do not reveal correct choices until after a completed attempt, or after the last one if the activity is set that way. Backup, restore and privacy export include quiz attempts and grade components.

This package has local lint and smoke checks. A live Moodle 4.4 site and real provider key are needed to verify the full upload, generation, audio and gradebook flow before wider use.

Version 0.9.0 adds two settings to each activity: the number of quiz attempts allowed, and whether correct answers appear after every attempt or only after the last. Existing activities keep unlimited attempts and show answers after every attempt.

Version 0.8.7 replaces the English-only logo and activity icon with a robot tutor that suits every subject, and shows the slogan "Drop a file. Get a complete lesson." to teachers in the lesson header. Lessons, grades and the plugin's technical name are unchanged.

Version 0.6.1 raises the response allowance for the long second generation stage on Gemini 3.5 Flash and reports distinct output limit, content restriction and short audio script failures. Install the updated ZIP and retry generation if the previous attempt failed at stage two.

Version 0.6.2 defaults new installations to Gemini 3.5 Flash Lite and gives it the same response allowance for the long second stage. Existing site settings are preserved: after upgrading, change Model ID to `gemini-3.5-flash-lite` and save it. The speech model setting is separate and is unchanged.

Version 0.6.3 preserves a draft when generated listening or speaking scripts are shorter than the target, and warns the teacher to review and expand them before publishing. Missing scripts still fail generation. Local eSpeak NG reads new audio at a measured 120 words per minute. Cloud speech remains a separate preparation step after the draft is saved.

Version 0.6.4 labels the first five sections and recap as ungraded practice, reserves submissions for the four assessed skills, and sends learners from the recap completion button to the quiz. New lesson prompts require self-contained content and keep worked examples in their teaching section. The quiz review colors correct and incorrect choices. Teacher response review starts with a list of students in the current published version. The activity icon and lesson header use the supplied tutor branding. Existing published lesson text and grades are not rewritten.

Version 0.6.5 adds a browser-only writing space for ungraded practice, keeps assessed submissions on the current section, and displays missing-answer messages beside inputs. It also keeps transcripts closed until opened and allows relevant supplementary source material in drafts.

Version 0.6.6 removes ungraded practice prompts and writing spaces from learner pages and draft editing. The first five sections teach the topic, and the recap summarizes it. New drafts leave non-assessed practice fields empty. Younger grades show a built-in lesson graphic and open, colorful vocabulary cards without additional provider requests. Draft review warns teachers about assessed questions mentioning unseen visuals. Existing published lesson text, grades, and the lesson JSON format remain compatible.

Version 0.6.7 requires a voice recording for new Speaking submissions. Learners may save optional notes for teacher review; notes and images are excluded from Speaking AI assessment. Speaking images cannot be submitted, text-based exact-answer checks do not run for Speaking, and a teacher can approve a new Speaking score only when the attempt has a recording. Previously released grades remain unchanged. Other skills and the final grade calculation are unchanged.
