<?php
defined('ABSPATH') || exit;
global $wpdb;
$t = array('Olama_Teacher_Syllabus', 'label');
$year = Olama_School_Academic::get_active_year();
if (!$year) {
    echo esc_html($t('No active academic year.', 'لا يوجد عام دراسي فعال.'));
    return;
}
$terms = array_column(Olama_School_Academic::get_semesters($year->id), 'semester_name', 'id');
$pairs = Olama_Teacher_Syllabus::pairs($year->id);
$labels = array();
foreach ($wpdb->get_results("SELECT s.id, s.grade_id, s.subject_name, g.grade_name
    FROM {$wpdb->prefix}olama_subjects s JOIN {$wpdb->prefix}olama_grades g ON g.id=s.grade_id") as $subject) {
    $labels[$subject->grade_id . '-' . $subject->id] = $subject->grade_name . ' — ' . $subject->subject_name;
}
$admin = current_user_can('manage_options');
$table = Olama_Teacher_Syllabus::table();
$rows = $admin ? $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM $table WHERE year_id=%d AND status IN ('pending','approved','returned')
     ORDER BY (status='pending') DESC, id ASC", $year->id
)) : array();
$statuses = array(
    'pending' => $t('Pending approval', 'بانتظار الاعتماد'),
    'approved' => $t('Approved', 'معتمد'),
    'returned' => $t('Returned for changes', 'معاد للتعديل')
);
$url = admin_url('admin-post.php');
?>
<div class="os-syllabus" dir="<?= Olama_School_Helpers::is_arabic() ? 'rtl' : 'ltr' ?>">
<?php if (isset($_GET['saved'])): ?>
    <div class="notice notice-success inline"><p><?= esc_html($t('Saved successfully.', 'تم الحفظ بنجاح.')) ?></p></div>
<?php endif; ?>
<?php if ($pairs && $terms): ?>
<section class="panel" id="os-outline" data-url="<?= esc_url(admin_url('admin-ajax.php')) ?>" data-nonce="<?= esc_attr(wp_create_nonce('olama_outline')) ?>">
    <h2><?= esc_html($t('Curriculum outline', 'وحدات المنهج')) ?></h2>
    <div class="fields">
    <?php foreach (array('term' => $terms, 'pair' => array_intersect_key($labels, $pairs)) as $field => $options): ?>
        <label><?= esc_html($field === 'term' ? $t('Semester', 'الفصل الدراسي') : $t('Grade and subject', 'الصف والمادة')) ?>
        <select required name="<?= esc_attr($field) ?>">
            <option value=""><?= esc_html($t('Select…', 'اختر…')) ?></option>
            <?php foreach ($options as $key => $value): ?>
                <option value="<?= esc_attr($key) ?>"><?= esc_html($value) ?></option>
            <?php endforeach; ?>
        </select></label>
    <?php endforeach; ?>
    </div>
    <p role="status" id="os-message"></p>
    <div id="os-editor" hidden></div>
    <dialog id="os-preview"></dialog>
</section>
<link rel="stylesheet" href="<?= esc_url(OLAMA_SCHOOL_URL . 'assets/css/teacher-outline.css?v=' . filemtime(OLAMA_SCHOOL_PATH . 'assets/css/teacher-outline.css')) ?>">
<script defer src="<?= esc_url(OLAMA_SCHOOL_URL . 'assets/js/teacher-outline.js?v=' . filemtime(OLAMA_SCHOOL_PATH . 'assets/js/teacher-outline.js')) ?>"></script>
<?php elseif (!$admin): ?>
<p><?= esc_html($t('No semesters or assigned subjects available.', 'لا توجد فصول دراسية أو مواد مسندة متاحة.')) ?></p>
<?php endif; ?>
<?php if ($admin): ?>
<section class="panel oc-review">
    <div class="oc-review-head">
        <h2><?= esc_html($admin ? $t('Review submissions', 'مراجعة المناهج') : $t('My submissions', 'مناهجي المرسلة')) ?></h2>
        <?php $counts = array_count_values(array_column($rows, 'status')); ?>
        <div class="oc-counts">
            <?php foreach ($statuses as $status => $label): ?>
                <span class="oc-status <?= esc_attr($status) ?>"><?= esc_html($label) ?> <b><?= (int) ($counts[$status] ?? 0) ?></b></span>
            <?php endforeach; ?>
        </div>
    </div>
<?php if (!$rows): ?>
    <div class="oc-empty">
        <svg viewBox="0 0 144 108" width="144" height="108" aria-hidden="true">
            <circle cx="72" cy="53" r="50" fill="#eef3ff"/>
            <g stroke="#4965c5" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round">
                <path d="M38 38h27l7 8h35v40H38z" fill="#aebffc"/>
                <rect x="51" y="18" width="46" height="59" rx="5" fill="white" transform="rotate(8 74 47)"/>
                <path d="M63 32l23 3m-24 6 16 2" stroke="#99afea"/>
                <path d="M31 52h82l-6 35H38z" fill="#dbe5ff"/>
                <path d="M64 63h16M24 29l-5-5m95 8 6-6m-3 14h8"/>
                <circle cx="102" cy="81" r="14" fill="#17846e" stroke="white"/>
                <path d="m96 81 4 4 8-9" stroke="white"/>
            </g>
        </svg>
        <h3><?= esc_html($t('No submissions yet', 'لا توجد مناهج مرسلة حتى الآن')) ?></h3>
        <p><?= esc_html($admin
            ? $t('Teacher submissions will appear here for review and approval.', 'ستظهر هنا مناهج المعلمين لمراجعتها واعتمادها بعد إرسالها.')
            : $t('Once you submit a syllabus, you can track its status here.', 'بعد إرسال المنهج، يمكنك متابعة حالة الاعتماد هنا.')) ?></p>
    </div>
<?php endif; ?>
<?php foreach ($rows as $row):
    $key = $row->grade_id . '-' . $row->subject_id;
    $teacher = get_userdata($row->teacher_id);
    ?>
    <details>
        <summary><span class="oc-status <?= esc_attr($row->status) ?>"><?= esc_html($statuses[$row->status]) ?></span>
            <strong><?= esc_html($labels[$key] ?? $key) ?></strong> ·
            <?= esc_html(($terms[$row->semester_id] ?? '—') . ' · ' . ($teacher->display_name ?? '—') ) ?> · <bdi dir="ltr"><?= esc_html($row->submitted_at) ?></bdi>
        </summary>
        <?php foreach (json_decode($row->units, true) as $unit): ?>
            <h3><?= esc_html($unit['name']) ?></h3>
            <ol><?php foreach ($unit['lessons'] as $i => $lesson): ?>
                <li><?= esc_html($lesson) ?>
                    <?php $d = $unit['details'][$i] ?? array();
                    if (!empty($d['from']) || !empty($d['to'])): ?>
                        · <?= esc_html($t('Pages', 'الصفحات')) ?> <bdi><?= esc_html(($d['from'] ?: '…') . '–' . ($d['to'] ?: '…')) ?></bdi>
                    <?php endif; ?>
                    <?php if (!empty($d['periods'])): ?> · <?= esc_html($t('Periods', 'الحصص')) ?> <?= (int) $d['periods'] ?><?php endif; ?></li>
            <?php endforeach; ?></ol>
        <?php endforeach; ?>
        <?php if ($admin && $row->status === 'pending' && (int) $row->teacher_id !== get_current_user_id()): ?>
            <form method="post" action="<?= esc_url($url) ?>">
                <?php wp_nonce_field('olama_syllabus'); ?>
                <input type="hidden" name="action" value="olama_syllabus">
                <input type="hidden" name="submission" value="<?= (int) $row->id ?>">
                <label><?= esc_html($t('Feedback if returned', 'ملاحظة عند الإعادة')) ?><textarea name="feedback" rows="2"></textarea></label>
                <button class="button button-primary" name="decision" value="approved"><?= esc_html($t('Approve and add to curriculum', 'اعتماد وإضافة إلى المنهج')) ?></button>
                <button class="button" name="decision" value="returned"><?= esc_html($t('Return for changes', 'إعادة للتعديل')) ?></button>
            </form>
        <?php endif; ?>
    </details>
<?php endforeach; ?>
</section>
<?php endif; ?>
</div>
