<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf" content="<?php echo e(\App\Core\Auth::csrfToken()); ?>">
    <title><?php echo e($title ?? 'meu_financeiro'); ?></title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
