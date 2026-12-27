<?php
defined('ABSPATH') || exit;

final class Olama_Syllabus_Review
{
    public static function ajax()
    {
        global $wpdb;
        check_ajax_referer('olama_review', 'nonce');
        $year = Olama_School_Academic::get_active_year();
        $term = absint($_POST['term'] ?? 0);
        if (!current_user_can('manage_options') || !$year ||
            !isset(array_column(Olama_School_Academic::get_semesters($year->id), null, 'id')[$term])) {
            wp_send_json_error(null, 403);
        }
        $table = Olama_Teacher_Syllabus::table();
        $decision = sanitize_key($_POST['decision'] ?? '');
        if ($decision) {
            $ids = array_unique(array_map('absint', explode(',', wp_unslash($_POST['ids'] ?? ''))));
            $note = sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''));
            if (!in_array($decision, array('approved', 'returned'), true) || in_array(0, $ids, true)
                || ($decision === 'returned' && $note === '')) {
                wp_send_json_error(null, 422);
            }
            sort($ids, SORT_NUMERIC);
            if ($wpdb->query('START TRANSACTION') === false) {
                wp_send_json_error(null, 500);
            }
            foreach ($ids as $id) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM $table WHERE id=%d AND year_id=%d AND semester_id=%d AND status='pending' FOR UPDATE",
                    $id, $year->id, $term
                ));
                if (!$row || (int) $row->teacher_id === get_current_user_id()
                    || $row->grade_id . '-' . $row->subject_id !== ($_POST['pair'] ?? '')) {
                    $wpdb->query('ROLLBACK');
                    wp_send_json_error(null, 409);
                }
                $changes = array('status' => $decision, 'reviewer_id' => get_current_user_id());
                if ($decision === 'returned') {
                    $units = json_decode($row->units, true);
                    foreach ($units as &$unit) {
                        $unit['note'] = $note;
                    }
                    unset($unit);
                    $changes['units'] = wp_json_encode($units);
                } elseif (!Olama_Teacher_Syllabus::publish($row)) {
                    $wpdb->query('ROLLBACK');
                    wp_send_json_error(null, 500);
                }
                if ($wpdb->update($table, $changes, array('id' => $id)) !== 1) {
                    $wpdb->query('ROLLBACK');
                    wp_send_json_error(null, 409);
                }
            }
            if ($wpdb->query('COMMIT') === false) {
                wp_send_json_error(null, 500);
            }
        }

        $cells = array();
        foreach (Olama_School_Subject::get_subjects(true) as $s) {
            $key = $s->grade_id . '-' . $s->id;
            $cells[$key] = array('key' => $key, 'grade' => $s->grade_name, 'subject' => $s->subject_name,
                'teachers' => array(), 'records' => array(), 'confirmed' => array(), 'last' => '');
        }
        $assignments = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT a.grade_id,a.subject_id,a.teacher_id,u.display_name
             FROM {$wpdb->prefix}olama_teacher_assignments a
             JOIN {$wpdb->users} u ON u.ID=a.teacher_id
             WHERE a.academic_year_id=%d", $year->id
        ));
        foreach ($assignments as $a) {
            $key = $a->grade_id . '-' . $a->subject_id;
            if (isset($cells[$key])) {
                $cells[$key]['teachers'][$a->teacher_id] = $a->display_name;
            }
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.*,u.display_name FROM $table s LEFT JOIN {$wpdb->users} u ON u.ID=s.teacher_id
             WHERE year_id=%d AND semester_id=%d AND status<>'withdrawn' ORDER BY s.id", $year->id, $term
        ));
        if ($wpdb->last_error) {
            wp_send_json_error(null, 500);
        }
        foreach ($rows as $row) {
            $key = $row->grade_id . '-' . $row->subject_id;
            if (!isset($cells[$key])) {
                continue;
            }
            $cell = &$cells[$key];
            $cell['last'] = max($cell['last'], $row->submitted_at);
            if ($row->status === 'complete') {
                $cell['confirmed'][] = $row->teacher_id;
                continue;
            }
            $cell['teachers'][$row->teacher_id] = $row->display_name ?: '#' . $row->teacher_id;
            $units = json_decode($row->units, true);
            if ($row->status === 'draft') {
                // Only expose progress, never the contents of an unpublished draft.
                $units = array_values(array_filter($units, static fn($u) =>
                    strlen($u['name']) || array_filter($u['lessons'], 'strlen')));
                if (!$units) {
                    continue;
                }
                $units = array_map(static fn($u) => array('count' => count(array_filter($u['lessons'], 'strlen'))), $units);
            }
            $cell['records'][] = array('id' => $row->id, 'teacher' => $row->teacher_id, 'status' => $row->status,
                'canReview' => $row->status === 'pending' && (int) $row->teacher_id !== get_current_user_id(),
                'units' => $units);
            unset($cell);
        }
        wp_send_json_success(array_values($cells));
    }
}
add_action('wp_ajax_olama_review', array('Olama_Syllabus_Review', 'ajax'));
