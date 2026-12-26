# Cross Duel (mod_crossduel)

**0.4.0 RC3 · Build 2026122601 · Sandbox evaluation**

Cross Duel helps learners practise recalling vocabulary and concepts. They can solve a crossword alone or work in pairs. One partner solves Across clues and the other solves Down clues. Each correct answer reveals letters that can help with the next clue.

For a short debrief, ask each learner to explain one answer they needed a crossing letter to recall. This gives the teacher evidence beyond the final score.

## Create and test a board

1. Add Cross Duel to a course. Enter up to 50 answers, one per line, separating each answer from its clue with a single vertical bar. Blank lines are ignored.

   ```text
   ZLOTY|Currency of Poland
   NEW YORK|US city nicknamed the Big Apple
   WELL-BEING|A state of health and happiness
   ```

2. Choose the hint percentage, invitation settings, scoring and attempts before play. Preview the layout and check for skipped answers.
3. Choose **Approve layout and test** for an ungraded rehearsal. Choose **Approve layout and find players** to enter normal play.
4. Explain that spaces and hyphens occupy no squares. Learners may enter NEW YORK or NEWYORK, and WELL-BEING or WELLBEING. Clues show these lengths as 3, 4 and 4-5 respectively. Across and Down clues sharing a start square share a number.

## Invitations

The default lists eligible players seen in this activity in the last three minutes. Wider lists may include offline participants. Section mode checks access to the section. Course mode still checks activity access, so both lists can coincide. Use Moodle Separate groups to limit learners to group peers.

Wider lists require permission to view course participants. Otherwise the activity list applies. Wider modes limit each sender to three invitations per activity in 15 minutes. Check the Moodle notification bell and your notification preferences. Invitations can arrive silently. Open the activity to accept or decline within 15 minutes.

Keep the activity tab active to see updates. Checks pause in hidden tabs and after ten idle minutes. Return to the tab or press a key to resume.

## Grades and replay

The solo progress cut-off for pairing is separate from the Moodle grade to pass. By default there is no wrong-answer deduction. With 20 placed words and 80 available marks, each word is worth 4. A penalty of 0.25 costs 1 mark per incorrect guess on that word until its value reaches zero. The word still needs solving. Individual deductions affect the player who guessed. Shared deductions affect both partners.

With one attempt, solo progress earns credit as words are solved. A completed paired board replaces solo credit. With multiple attempts, only completed boards count. Scores of 80 and 60 give a highest score of 80 or an average of 70. **Start another attempt** opens a fresh board for that learner. The partner can still review the completed board. An unfinished replay leaves the previous grade intact.

### Opening hints

Choose 0% to start without hints on any board. Solved answers still reveal crossing letters. The default is 10% and the maximum is 50%. New activities count each occupied square once. The percentage rounds to the nearest whole square, with halves rounded up. A small board can start with zero hints. Starting letters have priority. Extra hints rotate among words and are spaced along each answer. A square stays hidden if revealing it would complete any answer at the start. This can reduce the actual count.

The same board and percentage give both learners the same hints after reload. Solving a clue reveals all of its letters, including crossings. Existing activities and restored older backups keep their original hint rule at positive percentages.

## Managing play and reusing a course

An inviter can withdraw an offer. Either player can confirm an early end to an unfinished game. This releases both players and keeps the move history. An abandoned game gives no team grade. Keep the activity visible to receive changes automatically. Use **Refresh players** to reload the list before typing an answer. This reloads the activity and clears any unsent text.

A teacher with activity management and preview rights can use the game number and status in Preview to release a stalled session. In separate groups this also requires access to all groups. Separate groups restrict pairing to eligible group peers. Configure groups before play begins.

For a new cohort, explicitly select the Cross Duel progress option in course reset. It clears attempts, moves, games, presence and associated grades for this course. The puzzle is retained. Resetting grades alone leaves play history available for grade recalculation.

## Installation and upgrades

Back up the database, Moodle data and code together before upgrading. Use Moodle’s plugin installer or replace the plugin directory under the active Moodle mod directory. Keep the folder name crossduel. Complete the upgrade through Site administration > Notifications. Never uninstall the previous activity to upgrade it.

Check the plugin directory listing for verified Moodle versions. The minimum in version.php is an installation requirement. Compatibility results apply only to the combinations tested.

## Privacy and implementation

The activity stores attempts, answers, participation, presence, moves and scores. Wider invitations use Moodle notifications. It implements Moodle’s Privacy API. Multiplayer state polling uses a Moodle external service. Rendering uses Mustache templates. The details panel uses the browser’s native disclosure control.

## Licence and author

GNU GPL v3 or later. See https://www.gnu.org/licenses/gpl-3.0.html

Johan Venter
