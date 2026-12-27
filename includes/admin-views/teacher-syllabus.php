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
<?php if ($admin && $terms):
    $active = Olama_School_Academic::get_active_semester($year->id);
    ?>
<section class="panel" id="os-review" data-url="<?= esc_url(admin_url('admin-ajax.php')) ?>"
    data-nonce="<?= esc_attr(wp_create_nonce('olama_review')) ?>">
    <h2><?= esc_html($t('Curriculum progress and approval', 'متابعة واعتماد المناهج')) ?></h2>
    <div class="sr-filters">
        <label><?= esc_html($t('Semester', 'الفصل الدراسي')) ?>
            <select id="sr-term">
            <?php foreach ($terms as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?php selected($active->id ?? 0, $id); ?>><?= esc_html($name) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
    </div>
    <p role="status"></p>
    <div id="sr-body"></div>
    <dialog></dialog>
</section>
<link rel="stylesheet" href="<?= esc_url(OLAMA_SCHOOL_URL . 'assets/css/syllabus-review.css?v=' . filemtime(OLAMA_SCHOOL_PATH . 'assets/css/syllabus-review.css')) ?>">
<script defer src="<?= esc_url(OLAMA_SCHOOL_URL . 'assets/js/syllabus-review.js?v=' . filemtime(OLAMA_SCHOOL_PATH . 'assets/js/syllabus-review.js')) ?>"></script>
<?php endif; ?>
</div>
