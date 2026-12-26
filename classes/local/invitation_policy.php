<?php
// This file is part of Moodle - https://moodle.org/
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
 * Apply invitation visibility and notification rules.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Apply invitation visibility and notification rules.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class invitation_policy {
    /**
     * Validate the stored scope before saving.
     *
     * @param stdClass $data Teacher settings.
     */
    public static function validate(stdClass $data): void {
        if (isset($data->invitescope) && !in_array((string)$data->invitescope, ['0', '1', '2'], true)) {
            throw new \moodle_exception('invalidsetting', 'crossduel');
        }
    }

    /**
     * Confirm module access in the learner's own course information.
     *
     * @param \context_module $context Module context.
     * @param int $userid Candidate.
     * @param int $scope Invitation scope.
     * @return bool
     */
    public static function visible(\context_module $context, int $userid, int $scope): bool {
        $courseid = $context->get_course_context()->instanceid;
        $info = get_fast_modinfo($courseid, $userid);
        if (!$info->get_course()->visible && !has_capability('moodle/course:viewhiddencourses', $context, $userid)) {
            return false;
        }
        $cm = $info->get_cm($context->instanceid);
        if (!$cm->uservisible) {
            return false;
        }
        $section = $info->get_section_info($cm->sectionnum, MUST_EXIST);
        return $scope !== 1 || ($section->visible && $section->available);
    }

    /**
     * Avoid per-user lookups for ordinary unrestricted activities.
     *
     * @param stdClass $course Course.
     * @param \context_module $context Module context.
     * @param array $users Eligible enrolments.
     * @param int $scope Invitation scope.
     * @return array
     */
    public static function filter(stdClass $course, \context_module $context, array $users, int $scope): array {
        $info = get_fast_modinfo($course);
        $cm = $info->get_cm($context->instanceid);
        $section = $info->get_section_info($cm->sectionnum, MUST_EXIST);
        if (($course->visible ?? true) && $cm->visible && $section->visible && !$cm->availability && !$section->availability) {
            return $users;
        }
        return array_filter($users, static function ($user) use ($context, $scope) {
            return self::visible($context, $user->id, $scope);
        });
    }

    /**
     * Decide whether the wider roster is permitted.
     *
     * @param stdClass $activity Settings.
     * @param \context_module $context Module context.
     * @param int $userid Inviter.
     * @return int
     */
    public static function scope(stdClass $activity, \context_module $context, int $userid): int {
        $scope = (int)($activity->invitescope ?? 0);
        if (!in_array($scope, [1, 2], true)) {
            return 0;
        }
        return has_capability('moodle/course:viewparticipants', $context->get_course_context(), $userid) ? $scope : 0;
    }

    /**
     * Recheck availability while both player locks are held.
     *
     * @param stdClass $activity Activity settings.
     * @param int $sender Inviter.
     * @param int $recipient Partner.
     * @return bool
     */
    public static function free_pair(stdClass $activity, int $sender, int $recipient): bool {
        $id = (int)$activity->id;
        if (multiplayer_manager::user_is_busy($id, $sender) || multiplayer_manager::user_is_busy($id, $recipient)) {
            return false;
        }
        return empty($activity->invitescope) || !self::limited($id, $sender);
    }

    /**
     * Limit wider invitations, including those withdrawn immediately.
     *
     * @param int $activityid Activity.
     * @param int $sender Inviter.
     * @return bool
     */
    public static function limited(int $activityid, int $sender): bool {
        global $DB;
        $where = 'crossduelid = ? AND playera = ? AND timecreated > ?';
        $params = [$activityid, $sender, game_control::cutoff()];
        return $DB->count_records_select('crossduel_game', $where, $params) >= 3;
    }

    /**
     * Deliver an activity link without including an answer or an acceptance token.
     *
     * @param stdClass $cm Course module.
     * @param int $recipient Recipient.
     * @return bool
     */
    public static function notify(stdClass $cm, int $recipient): bool {
        global $USER;
        $user = \core_user::get_user($recipient, '*', MUST_EXIST);
        $notice = new \core\message\message();
        $notice->courseid = $cm->course;
        $notice->component = 'mod_crossduel';
        $notice->name = 'invitation';
        $notice->userfrom = \core_user::get_noreply_user();
        $notice->userto = $user;
        $notice->subject = get_string_manager()->get_string('noticesubject', 'crossduel', null, $user->lang);
        $notice->fullmessage = get_string_manager()->get_string('noticebody', 'crossduel', fullname($USER), $user->lang);
        $notice->fullmessageformat = FORMAT_PLAIN;
        $notice->fullmessagehtml = '';
        $notice->smallmessage = $notice->fullmessage;
        $notice->notification = 1;
        $url = new \moodle_url('/mod/crossduel/view.php', ['id' => $cm->id, 'showplayers' => 1]);
        $notice->contexturl = $url->out(false);
        $notice->contexturlname = get_string_manager()->get_string('noticeopen', 'crossduel', null, $user->lang);
        return message_send($notice) !== false;
    }
}
