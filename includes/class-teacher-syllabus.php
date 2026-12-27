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
        if (current_user_can('manage_options') || in_array('olama_teacher', wp_get_current_user()->roles, true)) {
            return true;
        }
        // Also support assigned staff with custom roles without loading the staff roster.
        global $wpdb;
        $year = Olama_School_Academic::get_active_year();
        return $year && get_current_user_id() && $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}olama_teacher_assignments WHERE academic_year_id=%d AND teacher_id=%d LIMIT 1",
            $year->id, get_current_user_id()
        ));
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
        if (!$year || !current_user_can('read')) {
            wp_die(esc_html__('Access denied.'));
        }
        $terms = array_column(Olama_School_Academic::get_semesters($year->id), 'semester_name', 'id');
        $table = self::table();
        $action = sanitize_key($_POST['decision'] ?? '');
        $user = get_current_user_id();
        if ($action === 'submit') {
            $term = absint($_POST['term'] ?? 0);
            $pair = self::pairs($year->id)[sanitize_text_field(wp_unslash($_POST['pair'] ?? ''))] ?? null;
            if (!$pair || !isset($terms[$term]) || empty($_POST['units']) || !is_array($_POST['units']) || empty($_POST['complete'])) {
                wp_die(self::label('Incomplete submission or invalid assignment.', 'البيانات ناقصة أو التكليف غير صالح.'));
            }
            $units = array();
            foreach (wp_unslash($_POST['units']) as $unit) {
                $name = sanitize_text_field($unit['name'] ?? '');
                $lessons = array_values(array_filter(array_map('sanitize_text_field',
                    preg_split('/\R/u', sanitize_textarea_field($unit['lessons'] ?? ''))), 'strlen'));
                if ($name === '' || mb_strlen($name) > 255 || !$lessons) {
                    wp_die(self::label('Each unit needs a title and lessons.', 'أدخل عنواناً ودروساً لكل وحدة.'));
                }
                $units[] = compact('name', 'lessons');
            }
            $ok = $wpdb->insert($table, array(
                'teacher_id' => $user, 'year_id' => $year->id, 'semester_id' => $term,
                'grade_id' => $pair->grade_id, 'subject_id' => $pair->subject_id,
                'units' => wp_json_encode($units), 'submitted_at' => current_time('mysql')
            ));
        } elseif (current_user_can('manage_options') && in_array($action, array('approved', 'returned'), true)) {
            $id = absint($_POST['submission'] ?? 0);
            $ok = false;
            if ($wpdb->query('START TRANSACTION') !== false) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM $table WHERE id=%d AND year_id=%d AND status='pending' FOR UPDATE", $id, $year->id
                ));
                $ok = $row && isset($terms[$row->semester_id]) && (int) $row->teacher_id !== $user
                    && ($action === 'returned' || self::publish($row))
                    && $wpdb->update($table, array('status' => $action, 'reviewer_id' => $user), array('id' => $id)) === 1;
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
                    'unit_id' => $unit_id, 'lesson_number' => $i + 1, 'lesson_title' => $title
                ))) {
                    return false;
                }
            }
        }
        return true;
    }
}
add_action('admin_post_olama_syllabus', array('Olama_Teacher_Syllabus', 'handle'));
