# Cross Duel 0.4.0 Stable

Build 2026122602

- Teachers can test boards without grades, set opening hints from 0% to 50% and use multi-word or hyphenated answers.
- Optional penalties and repeat attempts give learners feedback on how each answer affects their score.
- Teachers can choose invitation scope while respecting Moodle access and group settings.
- Improved clue display, language support, handling of simultaneous submissions and invitation privacy documentation.
- No changes to game logic or database schema since RC3.

## 0.4.0 RC3 · 2026122601

- Localise preview and error messages and format clue text once for display.
- Serialise first writes for attempts, answers and presence.
- Keep single-use form references in the Moodle session cache.
- Declare messaging, correct the polling service and retire unused UI and AJAX registration.
- Check language references in continuous integration.

# Cross Duel 0.4.0 RC2

Build 2026122600, 26 December 2026. Sandbox evaluation.

- Teachers can choose 0 to 50 percent opening hints. Zero starts with a blank board even for legacy puzzles.
- Solved clues still reveal crossing letters. Existing positive hint settings are preserved.
- Teacher guidance explains Moodle Separate groups. Learner guidance covers silent invitations.
- No new group controls, scoring changes or database migrations.

# Cross Duel 0.4.0 RC1

Build 2026122503, 25 December 2026. Release candidate for sandbox evaluation.
Based on d5cc9c9. This candidate updates release metadata and documentation only.
No schema or gameplay changes since the final Alpha 3 corrections.

- Teachers can rehearse a board without recording a learner attempt.
- Spaces and hyphens are optional when answering.
- Optional wrong-answer deductions can apply individually or to both partners.
- Optional repeat play supports highest or average grades across completed boards.
- Teachers can widen invitations to eligible section or course participants.
- Existing activities retain activity-only invitations, single attempts and their saved scoring settings.

Back up the site before upgrading. Check both learners' grades and a restored activity
in a sandbox before considering production deployment.

# Cross Duel 0.4.0 alpha 3

Build 2026122502. Existing activities keep activity-only invitations. Teachers can
opt into wider invitations with Moodle notifications and a 15-minute invitation window.
Separate groups and activity restrictions apply to all modes.

# Cross Duel 0.4.0 alpha 2b

QA build 2026122501. Multiple attempts are optional. Highest or average grading uses
only completed solo and shared boards. Each partner can replay independently.
Existing activities retain their original grading behaviour.

# Cross Duel 0.4.0 alpha 2a

Build 2026122402 for QA. Adds optional per-word penalties, individual or shared deductions,
answer feedback and grade recalculation. Existing activities keep zero penalties.
Multiple attempts and partner changes are outside this build.

# Cross Duel 0.4.0 alpha 1

Build 2026122401 for QA. No database schema or scoring changes.

- Teachers can test an approved board separately from learner attempts and the lobby.
- Clues show the lengths of word parts. Spaces and hyphens take no cells.
- Update CHANGES.md on the final candidate commit to run all seven QA workflows.

# Cross Duel 0.3.1 RC5

Build 2026122400 for Sandbox testing. No database schema change.

- List only unsolved answers in each clue selector. Solved clues remain visible in the clue list.
- Keep the turn and score unchanged if the selected clue is missing. Ask the player to choose again.
- Hide the answer form when the player has no remaining clues in their direction.

# Cross Duel 0.3.1 RC4

Build 2026122202 for Sandbox testing. No database schema change.

- Open the player list after layout approval for teachers who can play.
- Display incoming invitations immediately on detection and open the response controls.
- Add Refresh players and correct the multiplayer and completion messages.
- Request only the user fields needed for names and let the template escape display text.
- Preserve completed games, shared grades and the existing eligibility rules.

# Cross Duel 0.3.1 RC1

Build 2026122100 for Sandbox testing. No database schema change.

- Add invitation withdrawal, confirmed early exit and teacher recovery for unfinished games.
- Coordinate multiplayer writes and recheck eligibility on acceptance and play.
- Support separate groups, an explicit course reset option and removal of stale presence on activity deletion.
- Stop launching the game poller on completed boards and log activity list visits.
- Preserve the shared scoring model. Add regression tests for grade settings and learner lifecycle.

# Cross Duel 0.3 Stable

Build 2026121902

- Across and Down clues starting in the same square now share the board number in solo and multiplayer mode. Existing layouts display the correction without having to regenerate the board.
- New puzzles distribute opening hints across the board. Older puzzles retain their original opening rule.
- Corrected individual and bulk regrading and improved multiplayer turn handling.
- Reduced partner lookup queries and added safeguards for simultaneous invitations.
- Improved personal data deletion, activity backup and restoration.
- Added a keyboard-operated details panel, stronger focus indicators and a name for the crossword table.

Back up the site before upgrading in place. Existing activities should be retained. No database schema changes were introduced after build 2026121701.

The board remains a visual puzzle. Screen reader use of revealed letters and turn changes requires further evaluation.
