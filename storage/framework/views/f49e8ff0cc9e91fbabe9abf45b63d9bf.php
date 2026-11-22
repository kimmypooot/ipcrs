<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($form['kind']); ?> #<?php echo e($form['id']); ?> — <?php echo e($form['owner']['name']); ?></title>
    <style>
        @page { size: 14in 8.5in; margin: 0.35in; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8pt; line-height: 1.1; color: #000; padding: 0.35in; background: #fff; }
        .actions { margin-bottom: 10px; font-size: 10pt; }
        .actions a, .actions button { margin-right: 8px; font-size: 10pt; }
        h1 { text-align: center; font-size: 12pt; font-weight: bold; margin: 0 0 8px; text-transform: uppercase; }
        .intro { margin: 10px 0; line-height: 1.4; text-align: center; font-weight: bold; }
        .sign-line { text-align: right; padding: 6px; margin: 8px 0; }
        .sign-line div { border-top: 1px solid #000; width: 26%; margin: 60px 0 0 auto; padding: 2px; text-align: center; font-size: 6pt; font-weight: bold; }
        .date-line { text-align: right; margin-bottom: 4px; }
        .date-line span { width: 16%; display: inline-block; border-bottom: 1px solid #000; }
        .sig { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .sig td { border: 1px solid #000; padding: 0; vertical-align: top; }
        .sig-label { font-weight: bold; padding: 2px 5px; height: 15px; border-bottom: 1px solid #000; }
        .sig-space { height: 45px; }
        .sig-space-half { height: 22px; }
        .sig-sub { border-top: 1px solid #000; text-align: center; font-size: 6pt; padding: 2px 0; font-weight: bold; }
        .sig-sub-2 { border-bottom: 1px solid #000; text-align: center; font-size: 6pt; padding: 3px 0; font-weight: bold; }
        .date-cell { width: 40px; font-weight: bold; }
        .content-cell { width: 45%; }
        .scale { margin-left: auto; border-collapse: collapse; width: 20%; margin-top: 10px; margin-bottom: 10px; }
        .scale td { border: 1px solid #000; }
        .scale .vert { width: 18px; text-align: center; vertical-align: middle; font-size: 7pt; font-weight: bold; }
        .scale .vert span { display: block; transform: rotate(270deg); white-space: nowrap; width: 20px; }
        .scale .list { border-left: none; padding: 1px 4px; font-size: 8pt; line-height: 1.3; }
        .scale .list span { display: block; }
        table.grid { width: 100%; border-collapse: collapse; font-size: 7pt; }
        table.grid thead { display: table-header-group; background: #f2f2f2; }
        table.grid th, table.grid td { border: 1px solid #000; padding: 3px; text-align: left; vertical-align: top; }
        table.grid th { font-weight: bold; text-align: center; font-size: 6pt; }
        .section { background: #dbe5f1; font-weight: bold; }
        .empty td { height: 32px; }
        .final td { background: #f2f2f2; font-weight: bold; text-align: center; height: 25px; }
        .comments { min-height: 40px; white-space: pre-line; }
        .legend { font-size: 6pt; margin-top: 10px; padding-top: 4px; }
        .legend span { margin-left: 10px; }
        @media print { .actions { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
<?php
    $fields = $form['fields'];

    // Columns as the legacy sheet counts them: a group is one column per active sub-field.
    $subs = fn (array $f) => array_values(array_filter($f['sub_fields'] ?? [], fn ($s) => $s['active'] ?? true));
    $isGroup = fn (array $f) => ($f['data_type'] ?? '') === 'field_group';
    $columns = 0;
    $ratings = [];
    foreach ($fields as $f) {
        $span = $isGroup($f) ? count($subs($f)) : 1;
        $columns += $span;
        if (str_starts_with($f['field_key'], 'rating') && $isGroup($f)) {
            $ratings[] = ['start' => $columns - $span, 'end' => $columns];
        }
    }
    $hasGroups = collect($fields)->contains(fn ($f) => $isGroup($f) && count($subs($f)) > 0);

    $show = fn ($v) => is_array($v) ? implode(', ', $v) : (string) ($v ?? '');
    $upper = fn (?string $s) => $s !== null && $s !== '' ? mb_strtoupper($s) : null;

    $ownerName = $upper($form['owner']['name']) ?? '(Name and Position)';
    $ownerPosition = $form['owner']['position'] ?? '(Position)';
    $supName = $upper($form['supervisor']['name'] ?? null) ?? '';
    $supPosition = $form['supervisor']['position'] ?? '';
    $headName = $upper($form['office_head']['name'] ?? null) ?? '(Head of Office)';
    $headPosition = $form['office_head']['position'] ?? '(Position)';
?>
    <?php if (! ($pdf ?? false)): ?>
    <p class="actions">
        <button onclick="window.print()">Print</button>
        <a href="?section=target">Targets only</a>
        <a href="?">Targets and accomplishments</a>
        <a href="<?php echo e(route('forms.export', [$form['id'], 'pdf'])); ?>">Download PDF</a>
        <a href="<?php echo e(route('forms.export', [$form['id'], 'xlsx'])); ?>">Download Excel</a>
    </p>
    <?php endif; ?>

    <h1><?php echo e($form['title']); ?> (<?php echo e($form['kind']); ?>)</h1>

    <div class="intro">
        I, <?php echo e($ownerPosition); ?> <?php echo e($ownerName); ?>, commit to deliver and agree to be rated on the attainment of the following targets in accordance with the indicated measures for the period <?php echo e($form['period']); ?>.
    </div>

    <div class="sign-line"><div><?php echo e($ownerName); ?></div></div>
    <div class="date-line">Date: <span></span></div>

    <table class="sig">
        <tr>
            <td class="content-cell">
                <div class="sig-label">Reviewed by:</div>
                <div class="sig-space"></div>
                <div class="sig-sub"><?php echo e($supName); ?></div>
                <div class="sig-sub"><?php echo e($supPosition); ?></div>
            </td>
            <td class="date-cell"><div class="sig-label">Date</div><div class="sig-space"></div></td>
            <td class="content-cell">
                <div class="sig-label">Approved by:</div>
                <div class="sig-space"></div>
                <div class="sig-sub"><?php echo e($headName); ?></div>
                <div class="sig-sub"><?php echo e($headPosition); ?></div>
            </td>
            <td class="date-cell"><div class="sig-label">Date</div><div class="sig-space"></div></td>
        </tr>
    </table>

    <table class="scale">
        <tr>
            <td class="vert"><span>Rating Scale</span></td>
            <td class="list">
                <span>5 – Outstanding</span>
                <span>4 – Very Satisfactory</span>
                <span>3 – Satisfactory</span>
                <span>2 – Unsatisfactory</span>
                <span>1 – Poor</span>
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <?php $__currentLoopData = $fields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $f): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if($isGroup($f)): ?>
                        <?php if(count($subs($f))): ?><th colspan="<?php echo e(count($subs($f))); ?>"><?php echo e($f['label']); ?></th><?php endif; ?>
                    <?php else: ?>
                        <th <?php if($hasGroups): ?> rowspan="2" <?php endif; ?>><?php echo e($f['label']); ?></th>
                    <?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tr>
            <?php if($hasGroups): ?>
                <tr>
                    <?php $__currentLoopData = $fields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $f): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if($isGroup($f)): ?><?php $__currentLoopData = $subs($f); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $s): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><th><?php echo e($s['label']); ?></th><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?> <?php endif; ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tr>
            <?php endif; ?>
        </thead>
        <tbody>
            <?php $__currentLoopData = $form['functions']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fn): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php ($rows = $form['data'][$fn['key']] ?? []); ?>
                <tr class="section"><td colspan="<?php echo e($columns); ?>"><?php echo e($fn['name']); ?> (<?php echo e($fn['percent']); ?>%)</td></tr>

                <?php $__empty_1 = true; $__currentLoopData = $rows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr>
                        <?php $__currentLoopData = $fields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $f): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php if($isGroup($f)): ?>
                                <?php $__currentLoopData = $subs($f); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $s): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><td><?php echo e($show(($row[$f['field_key']] ?? [])[$s['field_key']] ?? '')); ?></td><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            <?php else: ?>
                                <td style="white-space: pre-line"><?php echo e($show($row[$f['field_key']] ?? '')); ?></td>
                            <?php endif; ?>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php for($i = 0; $i < 3; $i++): ?>
                        <tr class="empty"><?php for($c = 0; $c < $columns; $c++): ?><td></td><?php endfor; ?></tr>
                    <?php endfor; ?>
                <?php endif; ?>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

            <tr class="final">
                <?php ($cursor = 0); ?>
                <?php $__currentLoopData = $ratings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $n => $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if($r['start'] - $cursor > 0): ?><td colspan="<?php echo e($r['start'] - $cursor); ?>"><?php echo e($n === 0 ? 'Final Average Rating' : ''); ?></td><?php endif; ?>
                    <td colspan="<?php echo e($r['end'] - $r['start']); ?>"><?php echo e($form['final'] !== null ? $form['final'] : ''); ?></td>
                    <?php ($cursor = $r['end']); ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php if($cursor < $columns): ?><td colspan="<?php echo e($columns - $cursor); ?>"><?php echo e($ratings ? '' : 'Final Average Rating '.($form['final'] ?? '')); ?></td><?php endif; ?>
            </tr>
            <tr><td colspan="<?php echo e($columns); ?>" style="font-weight: bold">Comments and Recommendations for Development Purpose</td></tr>
            <tr><td colspan="<?php echo e($columns); ?>"><div class="comments"><?php echo e($form['data']['comments'] ?? ''); ?></div></td></tr>
        </tbody>
    </table>

    <table class="sig" style="margin-top: 0; border-top: none">
        <tr>
            <td class="content-cell" style="width: 28%; border-top: none">
                <div class="sig-label">Discussed with:</div>
                <div class="sig-space"></div>
                <div class="sig-sub"><?php echo e($ownerName); ?></div>
                <div class="sig-sub"><?php echo e($ownerPosition); ?></div>
            </td>
            <td class="date-cell" style="border-top: none"><div class="sig-label">Date</div><div class="sig-space"></div></td>
            <td class="content-cell" style="width: 28%; border-top: none">
                <div class="sig-label">Assessed by:</div>
                <div class="sig-sub-2"><p>I certify that I discussed my assessment of the performance with the employee</p></div>
                <div class="sig-space-half"></div>
                <div class="sig-sub"><?php echo e($supName); ?></div>
                <div class="sig-sub"><?php echo e($supPosition); ?></div>
            </td>
            <td class="date-cell" style="border-top: none"><div class="sig-label">Date</div><div class="sig-space"></div></td>
            <td class="content-cell" style="width: 28%; border-top: none">
                <div class="sig-label">Final Rating by:</div>
                <div class="sig-space"></div>
                <div class="sig-sub"><?php echo e($headName); ?></div>
                <div class="sig-sub"><?php echo e($headPosition); ?></div>
            </td>
            <td class="date-cell" style="border-top: none"><div class="sig-label">Date</div><div class="sig-space"></div></td>
        </tr>
    </table>

    <div class="legend">
        Legend:
        <span>1 - Quality</span><span>2 - Efficiency</span><span>3 - Timeliness</span><span>4 - Average</span>
    </div>
</body>
</html>
<?php /**PATH C:\xampp\htdocs\ipcrs-v2\resources\views/forms/print.blade.php ENDPATH**/ ?>