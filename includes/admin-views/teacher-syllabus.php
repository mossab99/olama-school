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
$where = $admin ? '' : $wpdb->prepare(' AND teacher_id=%d', get_current_user_id());
$rows = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM $table WHERE year_id=%d $where ORDER BY (status='pending') DESC, id DESC", $year->id
));
$statuses = array(
    'pending' => $t('Pending approval', 'بانتظار الاعتماد'),
    'approved' => $t('Approved', 'معتمد'),
    'returned' => $t('Returned for changes', 'معاد للتعديل')
);
$url = admin_url('admin-post.php');
?>
<style>
.os-syllabus{max-width:960px}
.os-syllabus .panel{background:white;border:1px solid #dcdcde;padding:18px;margin:14px 0;border-radius:6px}
.os-syllabus .fields{display:flex;flex-wrap:wrap;gap:16px;align-items:end}
.os-syllabus label{display:block;font-weight:600;flex:1;min-width:165px}
.os-syllabus :is(select,input[type=text],textarea){display:block;width:100%;max-width:none;margin:6px 0 12px;font-weight:400}
.os-syllabus fieldset{padding:14px 16px;background:#f6f8fa;border-inline-start:3px solid #2271b1;margin-bottom:14px}
.os-syllabus summary{cursor:pointer;line-height:2}
.os-syllabus summary span{color:#155981;background:#edf6ff;padding:4px 9px;border-radius:4px}
.os-syllabus ol{list-style:decimal;margin-inline-start:24px}
.os-syllabus details{overflow-wrap:anywhere}
</style>
<div class="os-syllabus" dir="<?= Olama_School_Helpers::is_arabic() ? 'rtl' : 'ltr' ?>">
<?php if (isset($_GET['saved'])): ?>
    <div class="notice notice-success inline"><p><?= esc_html($t('Saved successfully.', 'تم الحفظ بنجاح.')) ?></p></div>
<?php endif; ?>
<h2><?= esc_html($t('Teacher Syllabus', 'مناهج المعلمين') . ' · ' . $year->year_name) ?></h2>
<?php if ($pairs && $terms): ?>
<form class="panel" method="post" action="<?= esc_url($url) ?>" id="os-syllabus-form">
    <?php wp_nonce_field('olama_syllabus'); ?>
    <input type="hidden" name="action" value="olama_syllabus">
    <input type="hidden" name="decision" value="submit">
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
    <div id="os-unit-list">
        <fieldset>
            <label><?= esc_html($t('Unit title', 'عنوان الوحدة')) ?>
                <input type="text" required maxlength="255" name="units[0][name]">
            </label>
            <label><?= esc_html($t('Lessons · one title per line', 'الدروس · عنوان واحد في كل سطر')) ?>
                <textarea required rows="4" name="units[0][lessons]"></textarea>
            </label>
            <button type="button" class="button-link-delete" hidden><?= esc_html($t('Remove unit', 'حذف الوحدة')) ?></button>
        </fieldset>
    </div>
    <button type="button" class="button" id="os-add-unit">+ <?= esc_html($t('Add unit', 'إضافة وحدة')) ?></button>
    <p><?= esc_html($t('Approved units are added to the selected semester. Submit new units only.', 'تُضاف الوحدات المعتمدة إلى الفصل المختار. أرسل الوحدات الجديدة فقط.')) ?></p>
    <input type="hidden" name="complete" value="1">
    <button class="button button-primary"><?= esc_html($t('Save for approval', 'حفظ وإرسال للاعتماد')) ?></button>
</form>
<script>
(() => {
    const list = document.getElementById('os-unit-list');
    const template = list.firstElementChild.cloneNode(true);
    let index = 0;
    function refresh() {
        list.querySelectorAll('button').forEach(button => button.hidden = list.childElementCount === 1);
    }
    function addUnit() {
        const unit = template.cloneNode(true);
        index++;
        unit.querySelectorAll('input,textarea').forEach(field => {
            field.name = field.name.replace('[0]', '[' + index + ']');
            field.value = '';
        });
        list.append(unit);
        refresh();
        return unit;
    }
    document.getElementById('os-add-unit').onclick = () => addUnit().querySelector('input').focus();
    document.addEventListener('click', event => {
        const button = event.target.closest('.os-revise');
        if (!button) return;
        const form = list.closest('form');
        if (Array.from(list.querySelectorAll('input,textarea')).some(field => field.value.trim())
            && !window.confirm(<?= wp_json_encode($t('Replace the current draft?', 'استبدال المسودة الحالية؟')) ?>)) return;
        form.elements.term.value = button.dataset.term;
        form.elements.pair.value = button.dataset.pair;
        list.replaceChildren();
        JSON.parse(button.dataset.units).forEach(item => {
            const unit = addUnit();
            unit.querySelector('input').value = item.name;
            unit.querySelector('textarea').value = item.lessons.join('\n');
        });
        list.querySelector('input').focus();
    });
    list.onclick = event => {
        if (event.target.matches('button') && list.childElementCount > 1) {
            event.target.closest('fieldset').remove();
            refresh();
        }
    };
})();
</script>
<?php elseif (!$admin): ?>
<p><?= esc_html($t('No semesters or assigned subjects available.', 'لا توجد فصول دراسية أو مواد مسندة متاحة.')) ?></p>
<?php endif; ?>
<h2><?= esc_html($admin ? $t('Review submissions', 'مراجعة المناهج') : $t('My submissions', 'مناهجي المرسلة')) ?></h2>
<?php if (!$rows): ?>
<p><?= esc_html($t('No submissions yet.', 'لا توجد طلبات حتى الآن.')) ?></p>
<?php endif; ?>
<?php foreach ($rows as $row):
    $key = $row->grade_id . '-' . $row->subject_id;
    $teacher = get_userdata($row->teacher_id);
    ?>
    <details class="panel">
        <summary><span><?= esc_html($statuses[$row->status]) ?></span>
            <strong><?= esc_html($labels[$key] ?? $key) ?></strong> ·
            <?= esc_html(($terms[$row->semester_id] ?? '—') . ' · ' . ($teacher->display_name ?? '—') . ' · ' . $row->submitted_at) ?>
        </summary>
        <?php foreach (json_decode($row->units, true) as $unit): ?>
            <h3><?= esc_html($unit['name']) ?></h3>
            <ol><?php foreach ($unit['lessons'] as $lesson): ?>
                <li><?= esc_html($lesson) ?></li>
            <?php endforeach; ?></ol>
        <?php endforeach; ?>
        <?php if ($row->status === 'returned' && (int) $row->teacher_id === get_current_user_id() && isset($pairs[$key], $terms[$row->semester_id])): ?>
            <button type="button" class="button os-revise" data-units="<?= esc_attr($row->units) ?>"
                data-term="<?= (int) $row->semester_id ?>" data-pair="<?= esc_attr($key) ?>"><?= esc_html($t('Revise and resubmit', 'تعديل وإعادة إرسال')) ?></button>
        <?php endif; ?>
        <?php if ($admin && $row->status === 'pending' && (int) $row->teacher_id !== get_current_user_id()): ?>
            <form method="post" action="<?= esc_url($url) ?>">
                <?php wp_nonce_field('olama_syllabus'); ?>
                <input type="hidden" name="action" value="olama_syllabus">
                <input type="hidden" name="submission" value="<?= (int) $row->id ?>">
                <button class="button button-primary" name="decision" value="approved"><?= esc_html($t('Approve and add to curriculum', 'اعتماد وإضافة إلى المنهج')) ?></button>
                <button class="button" name="decision" value="returned"><?= esc_html($t('Return for changes', 'إعادة للتعديل')) ?></button>
            </form>
        <?php endif; ?>
    </details>
<?php endforeach; ?>
</div>
