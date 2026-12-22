// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * JavaScript behaviour for mod_crossduel.
 *
 * @module     mod_crossduel/poller
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['core/ajax', 'core/log'], function(Ajax, Log) {

    return {
        init: function(cmid, initialState) {

            const lastGameId = initialState && initialState.gameid ? initialState.gameid : 0;
            const lastStatus = initialState && initialState.status ? initialState.status : '';
            const lastModified = initialState && initialState.timemodified ? initialState.timemodified : 0;
            const lastMoveTime = initialState && initialState.lastmovetime ? initialState.lastmovetime : 0;
            let polling = false;
            let stopped = false;
            let delay = 3000;
            let timer = 0;
            let lastInput = Date.now();
            const idleLimit = 600000;

            /**
             * Detect changes including cancellation by the other player.
             *
             * @param {Object} response Current state.
             * @returns {boolean} Whether to reload.
             */
            function hasChanged(response) {
                if (!response.hasgame) {
                    return lastGameId !== 0;
                }
                return response.gameid !== lastGameId ||
                    response.status !== lastStatus ||
                    response.timemodified > lastModified ||
                    response.lastmovetime > lastMoveTime;
            }

            /**
             * Schedule one request at a time, stopping when idle.
             */
            function schedule() {
                window.clearTimeout(timer);
                timer = 0;
                const idle = Date.now() - lastInput;
                if (stopped || document.hidden || polling || idle >= idleLimit) {
                    return;
                }
                const next = idle > 60000 ? Math.max(15000, delay) : delay;
                timer = window.setTimeout(poll, next);
            }

            /**
             * Poll only a visible, recently used page.
             */
            function poll() {
                timer = 0;
                if (stopped || document.hidden || polling || Date.now() - lastInput >= idleLimit) {
                    return;
                }
                polling = true;
                Ajax.call([{
                    methodname: 'mod_crossduel_get_game_state',
                    args: {cmid: cmid}
                }])[0]
                .done(function(response) {
                    delay = 3000;
                    if (hasChanged(response)) {
                        stopped = true;
                        window.location.reload();
                    }
                })
                .fail(function(error) {
                    const code = error && error.errorcode;
                    if (['requireloginerror', 'invalidsesskey', 'servicerequireslogin', 'nopermissions'].includes(code)) {
                        stopped = true;
                    }
                    delay = Math.min(60000, delay * 2);
                    Log.error('CrossDuel polling error', error);
                })
                .always(function() {
                    polling = false;
                    schedule();
                });
            }

            /**
             * Resume after real interaction without postponing an existing timer.
             */
            function resume() {
                lastInput = Date.now();
                if (!timer) {
                    schedule();
                }
            }

            document.addEventListener('visibilitychange', function() {
                if (document.hidden) {
                    schedule();
                } else {
                    resume();
                }
            });
            document.addEventListener('pointerdown', resume);
            document.addEventListener('keydown', resume);
            schedule();
        }
    };
});
