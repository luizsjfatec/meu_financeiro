<?php // Props: label, type ('submit'|'button'), extraClass (string|null), action (string|null), group (string|null) ?>
<button
    type="<?php echo e($type ?? 'submit'); ?>"
    class="btn<?php echo !empty($extraClass) ? ' ' . e($extraClass) : ''; ?>"
    <?php if (!empty($action)): ?>data-action="<?php echo e($action); ?>"<?php endif; ?>
    <?php if (!empty($group)): ?>data-group="<?php echo e($group); ?>"<?php endif; ?>
><?php echo e($label ?? 'Enviar'); ?></button>
