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
<div class="os-syllabus" dir="<?= Olama_School_Helpers::is_arabic() ? 'rtl' : 'ltr' ?>">
<?php if (isset($_GET['saved'])): ?>
    <div class="notice notice-success inline"><p><?= esc_html($t('Saved successfully.', 'تم الحفظ بنجاح.')) ?></p></div>
<?php endif; ?>
<?php if ($pairs && $terms): ?>
<form class="panel" method="post" action="<?= esc_url($url) ?>" id="os-syllabus-form">
    <?php wp_nonce_field('olama_syllabus'); ?>
    <input type="hidden" name="action" value="olama_syllabus">
    <input type="hidden" name="decision" value="submit">
    <h2><?= esc_html($t('New syllabus', 'إضافة منهج جديد')) ?></h2>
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
</section>
</div>
