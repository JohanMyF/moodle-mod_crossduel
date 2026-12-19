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
 * @module     mod_crossduel/ui
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery'], function($) {

    return {
        init: function() {

            /**
             * Attach controls to each panel once.
             */
            function setupCollapsiblePanels() {

                $('.crossduel-collapsible-panel').each(function() {

                    const panel = $(this);
                    const body = panel.find('.crossduel-collapsible-body');
                    const toggle = panel.find('.crossduel-toggle-link');

                    if (panel.data('initialized')) {
                        return;
                    }

                    panel.data('initialized', true);

                    setTimeout(function() {
                        body.slideUp(500);
                        panel.addClass('crossduel-collapsed');
                    }, 500);

                    toggle.on('click', function(e) {
                        e.preventDefault();

                        if (body.is(':visible')) {
                            body.slideUp(300);
                            panel.addClass('crossduel-collapsed');
                            toggle.text('Show details ▼');
                        } else {
                            body.slideDown(300);
                            panel.removeClass('crossduel-collapsed');
                            toggle.text('Hide details ▲');
                        }
                    });
                });
            }

            $(document).ready(function() {
                setupCollapsiblePanels();
            });
        }
    };
});
