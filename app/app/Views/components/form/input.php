<?php
// Props: name, label, type ('text'|'email'|'password'), value, error (string|null), autocomplete, required (bool), minlength (int|null), maxlength (int|null), validityrule (string|null)
// Escapa tudo; nunca imprime senha de volta.
$id = $name;
$type = $type ?? 'text';
$value = ($type === 'password') ? '' : e($value ?? '');
?>
<div class="field">
    <label for="<?php echo e($id); ?>"><?php echo e($label ?? $name); ?></label>
    <input
        id="<?php echo e($id); ?>"
        name="<?php echo e($name); ?>"
        type="<?php echo e($type); ?>"
        value="<?php echo $value; ?>"
        <?php if (!empty($autocomplete)): ?>autocomplete="<?php echo e($autocomplete); ?>"<?php endif; ?>
        <?php if (!empty($required)): ?>required<?php endif; ?>
        <?php if (!empty($minlength)): ?>minlength="<?php echo e((int) $minlength); ?>"<?php endif; ?>
        <?php if (!empty($maxlength)): ?>maxlength="<?php echo e((int) $maxlength); ?>"<?php endif; ?>
        <?php if (!empty($validityrule)): ?>data-validityrule="<?php echo e($validityrule); ?>"<?php endif; ?>
    >
    <?php if (!empty($error)): ?>
        <p class="field-error" id="<?php echo e($id); ?>Error"><?php echo e($error); ?></p>
    <?php elseif (!empty($validityrule)): ?>
        <p class="field-error" id="<?php echo e($id); ?>Error" hidden></p>
    <?php endif; ?>
    <?php if (($validityrule ?? '') === 'password'): ?>
        <ul class="password-help" data-password-help>
            <li data-check="minlength">Ao menos 8 caracteres</li>
            <li data-check="minuscula">Pelo menos uma letra minúscula</li>
            <li data-check="maiuscula">Pelo menos uma letra maiúscula</li>
            <li data-check="digito">Pelo menos um dígito</li>
            <li data-check="simbolo">Pelo menos um símbolo (!@#$%^&amp;*(),.?":{}|&lt;&gt;)</li>
        </ul>
    <?php endif; ?>
</div>
