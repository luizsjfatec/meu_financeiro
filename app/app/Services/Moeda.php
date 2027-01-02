<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Dinheiro em centavos (inteiro), nunca float. Parsing aceita o formato
 * brasileiro (1.234,56), o americano (1,234.56 / 1234.56) e variações
 * comuns de extrato: "R$ 1.234,56", "-50,00", "(50,00)" (negativo),
 * "1.234,56-" (negativo). Formatação é sempre pt-BR: "R$ 1.234,56".
 */
final class Moeda
{
    /** @return int|null centavos, ou null se não for um valor monetário */
    public static function parse(string $bruto): ?int
    {
        $s = trim($bruto);
        if ($s === '') {
            return null;
        }
        $s = preg_replace('/^[Rr]\$\s*/', '', $s) ?? $s;
        $negativo = false;
        if (str_starts_with($s, '(') && str_ends_with($s, ')')) {
            $negativo = true;
            $s = substr($s, 1, -1);
        }
        if (str_ends_with($s, '-')) {
            $negativo = true;
            $s = substr($s, 0, -1);
        }
        if (str_starts_with($s, '-')) {
            $negativo = true;
            $s = substr($s, 1);
        } elseif (str_starts_with($s, '+')) {
            $s = substr($s, 1);
        }
        $s = trim($s);
        if (!preg_match('/^[0-9][0-9\.,]*$/', $s)) {
            return null;
        }

        // Decide o separador decimal: o último de '.' ou ',' presente.
        $posPonto = strrpos($s, '.');
        $posVirgula = strrpos($s, ',');
        if ($posVirgula !== false && ($posPonto === false || $posVirgula > $posPonto)) {
            // Decimal é vírgula (brasileiro): '.' são milhares.
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif ($posPonto !== false) {
            // Decimal é ponto (americano): ',' são milhares.
            $s = str_replace(',', '', $s);
        }

        if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $s, $m)) {
            return null;
        }
        $centavos = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0', STR_PAD_RIGHT);
        return $negativo ? -$centavos : $centavos;
    }

    public static function format(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $abs = abs($centavos);
        return $sinal . 'R$ ' . number_format(intdiv($abs, 100), 0, '', '.')
            . ',' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Formata centavos no padrão pt-BR sem prefixo monetário. */
    public static function formatNumero(int $centavos): string
    {
        return str_replace('R$ ', '', self::format($centavos));
    }
}
