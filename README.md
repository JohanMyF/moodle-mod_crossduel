# Cross Duel (mod_crossduel)

Cross Duel is a two-player, turn-based crossword activity module for Moodle.

It supports both single-player practice and pseudo-real-time multiplayer gameplay, where learners take turns solving crossword clues on a shared board.

---

## ✨ Features

- Automatic crossword layout generation from a simple word list
- Two-player “ping-pong” gameplay (pseudo-real-time)
- Teacher preview and approval of generated layouts
- Configurable reveal percentage and pass threshold
- Gradebook integration
- Players can resume a saved game. Arrange to be online together for the invitation. After approval, teachers with play permission go straight to the activity. Incoming invitations open automatically. Checks pause in hidden tabs and after ten idle minutes. Return to the tab or press a key to resume. Use a separate activity for a new game after completion.
- Safe single-player mode for practice and testing


### Opening hints

New activities count each occupied square once. The percentage rounds to the nearest whole square, with halves rounded up. A small board can start with zero hints. Starting letters have priority. Extra hints rotate among words and are spaced along each answer. A square stays hidden if revealing it would complete any answer at the start. This can reduce the actual count.

The same board and percentage give both learners the same hints after reload. Solving a clue reveals all of its letters, including crossings. Existing activities and restored older backups keep their original hint rule.

---

## 📝 Authoring Content

Teachers define the crossword using a simple format:

word|clue

Example:
algorithm|A step-by-step procedure
variable|A named value that can change
loop|A repeated sequence of instructions

### Rules
- One entry per line
- Use a single | to separate word and clue
- Blank lines are ignored
- Maximum of 50 entries. Check the preview for words that could not be placed.
- Simple single words work best for layout generation

---

## 🧑‍🏫 Teacher Workflow

1. Create activity and enter word list  
2. Open Preview  
3. Review generated layout  
4. Approve layout  
5. Students can now play  

---

## 🎮 Gameplay

- Players take turns solving words
- Each correct answer reveals part of the shared crossword
- Across and Down clues starting on the same square share its number. Gaps in the numbering are intentional.
- Progress is saved between sessions
- The game ends when all words are solved or conditions are met

---

## Managing play and reusing a course

An inviter can withdraw an offer. Either player can confirm an early end to an unfinished game. This releases both players and keeps the move history. An abandoned game gives no team grade. Completed partnerships still award both players full credit. Keep the activity visible to receive changes automatically. Use **Refresh players** to reload the list before typing an answer. This reloads the activity and clears any unsent text.

A teacher with activity management and preview rights can use the game number and status in Preview to release a stalled session. In separate groups this also requires access to all groups. Separate groups restrict pairing to eligible group peers. Configure groups before play begins.

For a new cohort, explicitly select the Cross Duel progress option in course reset. It clears attempts, moves, games, presence and associated grades for this course. The puzzle is retained. Resetting grades alone leaves play history available for grade recalculation.

## Installation and upgrades

Cross Duel 0.3.1 RC5 (build 2026122400). Back up the database, Moodle data and code together before upgrading. Use Moodle’s plugin installer or replace the plugin directory under the active Moodle mod directory. Keep the folder name crossduel. Complete the upgrade through Site administration > Notifications. Never uninstall the previous activity to upgrade it.

Check the plugin directory listing for verified Moodle versions. The minimum in version.php is an installation requirement. Compatibility results apply only to the combinations tested.

## Privacy and implementation

The activity stores attempts, answers, participation and moves. It implements Moodle’s Privacy API. Multiplayer state polling uses a Moodle external service. Rendering uses Mustache templates. The details panel uses the browser’s native disclosure control.

## Licence and author

GNU GPL v3 or later. See https://www.gnu.org/licenses/gpl-3.0.html

Johan Venter
