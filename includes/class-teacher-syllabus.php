<?php
defined('ABSPATH') || exit;

final class Olama_Teacher_Syllabus
{
    public static function label($en, $ar)
    {
        return Olama_School_Helpers::is_arabic() ? $ar : $en;
    }

    public static function available()
    {
        return current_user_can('manage_options') ||
            (current_user_can('olama_access_curriculum_mgmt') && current_user_can('olama_teacher_syllabus'));
    }

    public static function pairs($year)
    {
        $pairs = array();
        foreach (Olama_School_Teacher::get_all_assignments(get_current_user_id(), $year) as $row) {
            $pairs[$row->grade_id . '-' . $row->subject_id] = $row;
        }
        return $pairs;
    }

    public static function table()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'olama_teacher_syllabi';
        if (!get_option('olama_syllabi_installed')) {
            $result = $wpdb->query("CREATE TABLE IF NOT EXISTS $table (
                id bigint unsigned AUTO_INCREMENT PRIMARY KEY,
                teacher_id bigint unsigned NOT NULL,
                year_id bigint unsigned NOT NULL,
                semester_id bigint unsigned NOT NULL,
                grade_id bigint unsigned NOT NULL,
                subject_id bigint unsigned NOT NULL,
                units longtext NOT NULL,
                status varchar(12) NOT NULL DEFAULT 'pending',
                reviewer_id bigint unsigned DEFAULT NULL,
                submitted_at datetime NOT NULL,
                KEY review (year_id, status, teacher_id)
            ) ENGINE=InnoDB " . $wpdb->get_charset_collate());
            if ($result === false) {
                wp_die(self::label('Cannot open syllabus storage.', 'تعذر فتح سجل المناهج.'));
            }
            update_option('olama_syllabi_installed', 1, false);
        }
        return $table;
    }

    public static function handle()
    {
        global $wpdb;
        check_admin_referer('olama_syllabus');
        $year = Olama_School_Academic::get_active_year();
        if (!$year || !self::available() || !current_user_can('read')) {
            wp_die(esc_html__('Access denied.'));
        }
        $terms = array_column(Olama_School_Academic::get_semesters($year->id), 'semester_name', 'id');
        $table = self::table();
        $action = sanitize_key($_POST['decision'] ?? '');
        $user = get_current_user_id();
        if (current_user_can('manage_options') && in_array($action, array('approved', 'returned'), true)) {
            $id = absint($_POST['submission'] ?? 0);
            $ok = false;
            if ($wpdb->query('START TRANSACTION') !== false) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM $table WHERE id=%d AND year_id=%d AND status='pending' FOR UPDATE", $id, $year->id
                ));
                $changes = array('status' => $action, 'reviewer_id' => $user);
                if ($row && $action === 'returned') {
                    $units = json_decode($row->units, true);
                    foreach ($units as &$item) {
                        $item['note'] = sanitize_textarea_field(wp_unslash($_POST['feedback'] ?? ''));
                    }
                    unset($item);
                    $changes['units'] = wp_json_encode($units);
                }
                $ok = $row && isset($terms[$row->semester_id]) && (int) $row->teacher_id !== $user
                    && ($action === 'returned' || self::publish($row))
                    && $wpdb->update($table, $changes, array('id' => $id)) === 1;
                if ($ok) {
                    $ok = $wpdb->query('COMMIT') !== false;
                } else {
                    $wpdb->query('ROLLBACK');
                }
            }
        } else {
            wp_die(esc_html__('Access denied.'));
        }
        if (!$ok) {
            wp_die(self::label('Could not save. Refresh the review list and try again.', 'تعذر الحفظ. حدّث قائمة المراجعة وحاول مجدداً.'));
        }
        wp_safe_redirect(admin_url('admin.php?page=olama-school-curriculum&tab=teacher_syllabus&saved=1'));
        exit;
    }

    private static function previous($year, $term, $pair)
    {
        global $wpdb;
        $prior = null;
        foreach (Olama_School_Academic::get_years() as $candidate) {
            if ($candidate->start_date < $year->start_date && (!$prior || $candidate->start_date > $prior->start_date)) {
                $prior = $candidate;
            }
        }
        if (!$prior) {
            return array();
        }
        $ordered = static function ($id) {
            $list = Olama_School_Academic::get_semesters($id);
            usort($list, static fn($a, $b) => strcmp($a->start_date, $b->start_date));
            return array_map('intval', array_column($list, 'id'));
        };
        $index = array_search($term, $ordered($year->id), true);
        $old = $ordered($prior->id)[$index] ?? 0;
        if (!$old) {
            return array();
        }
        $units = array();
        foreach ($wpdb->get_results($wpdb->prepare(
            "SELECT u.id, u.unit_name, l.lesson_title, l.periods
             FROM {$wpdb->prefix}olama_curriculum_units u
             LEFT JOIN {$wpdb->prefix}olama_curriculum_lessons l ON l.unit_id=u.id
             WHERE u.grade_id=%d AND u.subject_id=%d AND u.semester_id=%d
             ORDER BY u.unit_number+0,u.id,l.lesson_number+0,l.id",
            $pair->grade_id, $pair->subject_id, $old
        )) as $row) {
            $units[$row->id] ??= array('name' => $row->unit_name, 'lessons' => array(), 'details' => array());
            if ($row->lesson_title !== null) {
                $units[$row->id]['lessons'][] = $row->lesson_title;
                $units[$row->id]['details'][] = array('periods' => (int) $row->periods);
            }
        }
        return array_values($units);
    }

    public static function workspace()
    {
        global $wpdb;
        check_ajax_referer('olama_outline', 'nonce');
        $year = Olama_School_Academic::get_active_year();
        $term = absint($_POST['term'] ?? 0);
        $user = get_current_user_id();
        $op = sanitize_key($_POST['op'] ?? '');
        if (!$year || !self::available() || !current_user_can('read')
            || !isset(array_column(Olama_School_Academic::get_semesters($year->id), null, 'id')[$term])
            || !($pair = self::pairs($year->id)[$_POST['pair'] ?? ''] ?? null)
            || !in_array($op, array('load', 'save', 'edit', 'send'), true)) {
            wp_send_json_error(null, 403);
        }
        if ($op === 'send' || $op === 'save') {
            $input = json_decode(wp_unslash($_POST['units'] ?? ''), true);
            if (!is_array($input) || (!$input && $op === 'send')) {
                wp_send_json_error(null, 422);
            }
            $units = array();
            foreach ($input as $item) {
                $name = sanitize_text_field($item['name'] ?? '');
                $note = sanitize_textarea_field($item['note'] ?? '');
                $lessons = $details = array();
                foreach ((array) ($item['lessons'] ?? array()) as $i => $text) {
                    $title = sanitize_text_field($text);
                    $d = $item['details'][$i] ?? array();
                    $from = absint($d['from'] ?? 0);
                    $to = absint($d['to'] ?? 0);
                    $periods = absint($d['periods'] ?? 0) ?: 1;
                    if ($op === 'send' && ($title === '' || $periods > 127 || ($to && $to < $from))) {
                        wp_send_json_error(null, 422);
                    }
                    $lessons[] = $title;
                    $details[] = compact('from', 'to', 'periods');
                }
                if ($op === 'send' && ($name === '' || mb_strlen($name) > 255 || !$lessons)) {
                    wp_send_json_error(null, 422);
                }
                $units[] = compact('name', 'lessons', 'details', 'note');
            }
        }

        $table = self::table();
        $scope = array('teacher_id' => $user, 'year_id' => $year->id, 'semester_id' => $term,
            'grade_id' => $pair->grade_id, 'subject_id' => $pair->subject_id);
        $abort = static function ($code = 500) use ($wpdb) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(null, $code);
        };
        // Lock an existing parent even when this teacher has no draft yet.
        if ($wpdb->query('START TRANSACTION') === false ||
            !$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE", $user))) {
            $abort();
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,status,units FROM $table WHERE teacher_id=%d AND year_id=%d AND semester_id=%d
             AND grade_id=%d AND subject_id=%d AND status<>'withdrawn' ORDER BY id FOR UPDATE", array_values($scope)
        ));
        if ($wpdb->last_error) {
            $abort();
        }
        $draft = $records = array();
        $draft_id = 0;
        foreach ($rows as $row) {
            $row->units = json_decode($row->units, true);
            if ($row->status === 'draft') {
                $draft = $row->units;
                $draft_id = $row->id;
            } else {
                $records[$row->id] = $row;
            }
        }
        $version = static fn($id, $data) => md5(wp_json_encode(array((int) $id, $data)));
        if ($op !== 'load') {
            if (($_POST['version'] ?? '') !== $version($draft_id, $draft)) {
                $abort(409);
            }
            if ($op === 'edit') {
                $target = $records[absint($_POST['record'] ?? 0)] ?? null;
                if (!$target || !in_array($target->status, array('returned', 'pending'), true)
                    || $wpdb->update($table, array('status' => 'withdrawn'), array('id' => $target->id)) !== 1) {
                    $abort(409);
                }
                unset($records[$target->id]);
                $units = array_merge($draft, $target->units);
            }
            $draft = $op === 'send' ? array() : $units;
            $scope['submitted_at'] = current_time('mysql');
            if ($op === 'send') {
                $names = array();
                foreach ($records as $record) {
                    foreach ($record->units as $existing) {
                        $names[mb_strtolower(trim($existing['name']))] = true;
                    }
                }
                foreach ($units as $unit) {
                    $key = mb_strtolower(trim($unit['name']));
                    if (isset($names[$key])) {
                        $abort(422);
                    }
                    $names[$key] = true;
                }
                foreach ($units as $unit) {
                    unset($unit['note']);
                    if (!$wpdb->insert($table, $scope + array('units' => wp_json_encode(array($unit))))) {
                        $abort();
                    }
                }
            }
            if ($draft_id && !$draft) {
                if ($wpdb->delete($table, array('id' => $draft_id)) !== 1) {
                    $abort();
                }
                $draft_id = 0;
            } elseif ($draft_id) {
                if ($wpdb->update($table, array('units' => wp_json_encode($draft)), array('id' => $draft_id)) === false) {
                    $abort();
                }
            } elseif ($draft) {
                if (!$wpdb->insert($table, $scope + array('status' => 'draft', 'units' => wp_json_encode($draft)))) {
                    $abort();
                }
                $draft_id = $wpdb->insert_id;
            }
        }
        if ($wpdb->query('COMMIT') === false) {
            $abort();
        }
        $result = array('version' => $version($draft_id, $draft));
        if ($op === 'load' || $op === 'edit') {
            $result += array('draft' => $draft, 'records' => array_values($records),
                'previous' => self::previous($year, $term, $pair));
        }
        wp_send_json_success($result);
    }

    private static function publish($row)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'olama_curriculum_units';
        // Serialize numbering for concurrent approvals of the same subject.
        if (!$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}olama_subjects WHERE id=%d AND grade_id=%d FOR UPDATE",
            $row->subject_id, $row->grade_id
        ))) {
            return false;
        }
        $number = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(MAX(CAST(unit_number AS UNSIGNED)),0) FROM $table
             WHERE grade_id=%d AND subject_id=%d AND semester_id=%d FOR UPDATE",
            $row->grade_id, $row->subject_id, $row->semester_id
        ));
        $units = json_decode($row->units, true);
        if ($number === null || !$units) {
            return false;
        }
        foreach ($units as $unit) {
            if (!$wpdb->insert($table, array(
                'grade_id' => $row->grade_id, 'subject_id' => $row->subject_id,
                'semester_id' => $row->semester_id, 'unit_number' => ++$number, 'unit_name' => $unit['name']
            ))) {
                return false;
            }
            $unit_id = $wpdb->insert_id;
            foreach ($unit['lessons'] as $i => $title) {
                if (!$wpdb->insert($wpdb->prefix . 'olama_curriculum_lessons', array(
                    'unit_id' => $unit_id, 'lesson_number' => $i + 1, 'lesson_title' => $title,
                    'periods' => $unit['details'][$i]['periods'] ?? 1
                ))) {
                    return false;
                }
            }
        }
        return true;
    }
}
add_action('admin_post_olama_syllabus', array('Olama_Teacher_Syllabus', 'handle'));
add_action('wp_ajax_olama_outline', array('Olama_Teacher_Syllabus', 'workspace'));
