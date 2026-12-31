# Qawana proctoring (quizaccess_qawana)

Quiz access rule that only lets students take a quiz inside the **Qawana desktop app**,
a proctoring app for macOS and Windows that runs AI checks on the student's own computer
and reports incidents back to Moodle.

## Short description

Proctored quizzes: the quiz can only be attempted in the Qawana desktop app, and teachers
review incidents, captures and recordings from a report inside Moodle.

## Full description

When *Require the Qawana desktop app* is enabled in a quiz, students cannot attempt it from a
browser. The quiz page shows **Open in Qawana**: the plugin creates a single-use launch and the
app opens the quiz through Moodle web services, with the quiz's own settings, overrides and
access rules. During the exam the app locks the computer (full screen, single display, blocked
key combinations and forbidden processes), verifies the student's identity and watches for
incidents (no face, more than one person, phone, voices, leaving the window, extra displays,
devices connected...).

Inside Moodle the plugin adds:

- A **Qawana proctoring** section in the quiz settings: proctoring profile (Strict, Standard,
  Flexible, Open book, Lab, Monitor only) and individual controls, plus what to do with the grade when the attempt
  has incidents (hold it until reviewed, annul it, or nothing).
- Site settings where the institution sets the default profile and can lock any control for
  every quiz.
- A **Qawana report** per quiz: totals, filters and one row per attempt, with the timeline of
  each attempt grouped by question, camera and screen captures, room photos, the computer used and backup captures
  of each question.
- **No attempts left open**: if the app stops during the exam (computer turned off or closed) and the
  student does not reopen the exam within 15 minutes, a scheduled task finishes the attempt with the
  answers already saved. The time only counts while the site can reach the Qawana service.
- **Ignore an incident** with a required reason: it stops counting, but stays in the timeline with its
  photos and with who ignored it. The grade does not change.
- **Annul / revert / release grade** actions with a required reason, a full history table and
  log events.
- Optional **side recording** from the student's phone (second camera), watched or downloaded
  from the report according to capabilities, and a *Qawana reviewer* role.
- **Listen to the incident**: when voice is detected, the timeline plays the audio of that question, starting a few
  seconds before, and shows the words heard (automatic transcription by the Qawana service; it may contain mistakes).
- A copy of every evidence photo and audio clip in the Moodle file storage, next to the attempt.

## Requirements and paid service

- Moodle 4.1 LTS to 5.3 (tested on 4.1, 4.5 and 5.3.2), PHP 7.4+ (as your Moodle requires) with the `sodium` extension
  (bundled with PHP).
- MySQL/MariaDB or PostgreSQL.
- **A Qawana subscription.** The plugin is free and GPL, but it works together with the Qawana
  service (exam sessions, evidence storage, identity checks and the desktop app), which is a
  paid service for institutions. Institutions register at https://qawana.app and get a
  single-use **registration code** for each Moodle site. The free Discover plan has no time
  limit: one Moodle site and 30 exams per month.
- Web services enabled with the REST protocol, and `webservice/rest:use` allowed for students
  (the same requirement as the Moodle mobile app).
- Moodle cron running every minute (licence renewal, attempt review, evidence copy and closing of
  abandoned attempts).

## Installation

1. Install the ZIP from *Site administration > Plugins > Install plugins*, or unzip it into
   `mod/quiz/accessrule/qawana` (`public/mod/quiz/accessrule/qawana` on Moodle 5.1+) and visit
   *Site administration > Notifications*.
2. Enable web services and the REST protocol (*Site administration > Server > Web services >
   Overview*), and allow `webservice/rest:use` for the *Authenticated user* role.
3. Go to *Site administration > Plugins > Activity modules > Quiz > Qawana proctoring* and
   paste the registration code (the Qawana service URL comes prefilled). The site is linked and
   the first licence is downloaded. Until it is linked, the settings page shows the steps and
   quizzes cannot require Qawana.
4. In a quiz, open *Qawana proctoring* and enable *Require the Qawana desktop app*.

Students download the app from https://download.qawana.app/ (the URL can be changed in the
settings).

## How the app signs in (security)

The app never receives the student's Moodle password.

1. The student, logged in to Moodle, clicks **Open in Qawana** (POST with `sesskey`).
   `launch.php` stores a launch with a random reference and asks the Qawana service for a
   `qawana://` link and a backup code.
2. The app redeems the launch with the service and receives a `moodle_entry` token signed with
   Ed25519, valid for 60 seconds, which it POSTs to `enter.php`.
3. `enter.php` verifies the signature offline with the public keys stored at registration, the
   audience (this site), that the launch belongs to that user and quiz and has not expired, and
   that the token's `jti` was never used (`quizaccess_qawana_jti`).
4. It then issues a token for the *Qawana desktop app* web service (`quizaccess_qawana_app`),
   restricted to the quiz's course context and expiring with the launch. The access rule only
   allows attempts made with that token, so the quiz cannot be taken from a browser.

## Personal data

Described in the privacy provider (`classes/privacy/provider.php`). In short:

- Sent to the Qawana service: user id, quiz id and attempt id; username and email (can be
  turned off with *Send username and email*); proctoring events, camera and screen captures,
  room photos, identity photos (face and ID document); technical details of the computer.
- Sent to the Qawana service when a teacher ignores an incident: the teacher's user id, full name
  (not sent when *Send username and email* is off) and the reason.
- Stored by the Qawana recordings service when the second camera is used: video without audio.
- Stored by the Qawana recordings service for 30 days with the *Lab* profile (whole exam with camera
  and microphone) or the *Monitor only* profile (exam screen, without audio).
- Stored in Moodle: launches (a few hours), the review of each attempt, the annulment history
  and a copy of the evidence photos and audio. All of it is exported and deleted through the Privacy API.

## Capabilities

| Capability | Default roles |
| --- | --- |
| `quizaccess/qawana:viewreports` | Teacher, non-editing teacher, manager |
| `quizaccess/qawana:annulattempts` | Teacher, manager |
| `quizaccess/qawana:ignoreincidents` | Teacher, manager |
| `quizaccess/qawana:viewrecordings` | Teacher, non-editing teacher, manager |
| `quizaccess/qawana:downloadrecordings` | Teacher, manager |

## Languages

The plugin ships with English. Spanish, Portuguese (Brazil), German, French and Italian are
contributed through AMOS, Moodle's translation tool, and installed with the language packs.

## Tests

```bash
vendor/bin/phpunit --filter quizaccess_qawana
```

## Support

- Issues: https://github.com/exducere/moodle-quizaccess_qawana/issues
- Documentation: https://docs.qawana.app/moodle/

## License

Copyright 2026 Exducere Online. GNU GPL v3 or later, see `LICENSE`.
