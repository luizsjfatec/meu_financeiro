<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use Throwable;

/**
 * Converte extrato PDF em movimentos normalizados via Gemini
 * (Vertex AI). Adaptador de domínio sobre GeminiCliente: monta o
 * prompt, pede JSON e normaliza a saída — entrada não confiável,
 * tudo validado (data via ExtratoParser::parseData, valor em
 * centavos int) e conferido por ExtratoParser::concluir() antes
 * de qualquer gravação.
 *
 * Só PDF: o XLS binário (BIFF) é recusado pela API (mimeType não
 * suportado), então este serviço recusa qualquer outro mimeType.
 *
 * Sem credencial configurada, isConfigured() é falso e a importação
 * usa o parser local.
 */
final class GeminiExtratoService
{
    private GeminiCliente $cliente;

    public function __construct(?GeminiCliente $cliente = null)
    {
        $this->cliente = $cliente ?? new GeminiCliente();
    }

    public static function isConfigured(): bool
    {
        return GeminiCliente::isConfigured();
    }

    public function modelo(): string
    {
        return $this->cliente->modelo();
    }

    /**
     * Converte o PDF em array no formato de ExtratoParser::parse().
     *
     * @return array{formato:string, data_inicial:?string, data_final:?string,
     *               saldo_inicial_centavos:?int, saldo_final_centavos:?int,
     *               saldo_inicial_informado:bool, saldo_final_informado:bool,
     *               lancamentos:list<array{data:string, descricao:string, valor_centavos:int, fitid:?string, saldo_centavos:?int}>}
     * @throws InvalidArgumentException em qualquer falha (sem array parcial)
     */
    public function converter(string $conteudo, string $mime): array
    {
        if ($mime !== 'application/pdf' || !str_starts_with($conteudo, '%PDF')) {
            throw new InvalidArgumentException(
                'A conversão via Gemini aceita apenas arquivos PDF.'
            );
        }
        if (!self::isConfigured()) {
            throw new InvalidArgumentException(
                'Conversão via Gemini não configurada. Configure a conta de serviço e tente de novo.'
            );
        }

        try {
            $resposta = $this->cliente->gerarJson([
                ['text' => self::prompt()],
                ['inlineData' => ['mimeType' => 'application/pdf', 'data' => base64_encode($conteudo)]],
            ], ['temperature' => 0]);
        } catch (Throwable $e) {
            throw new InvalidArgumentException(
                'Não foi possível converter o PDF via Gemini. Tente de novo ou use outro formato.',
                previous: $e,
            );
        }

        return $this->normalizar($resposta);
    }

    private static function prompt(): string
    {
        return 'Você receberá um extrato bancário brasileiro em PDF. Extraia TODOS os '
            . 'movimentos, em ordem, sem inventar nem omitir nenhum. Responda apenas com '
            . 'JSON no formato: {"saldo_inicial_centavos": int|null, "saldo_final_centavos": int|null, '
            . '"lancamentos": [{"data": "dd/mm/aaaa", "descricao": "...", "valor_centavos": int}]}. '
            . 'valor_centavos é o valor em centavos, sinalizado: débito/saída negativo, crédito/entrada positivo. '
            . 'saldo_inicial_centavos e saldo_final_centavos só quando impressos no documento; caso contrário, null. '
            . 'Use descrições completas, como aparecem no extrato.';
    }

    /** @param array<string,mixed> $dados */
    private function normalizar(array $dados): array
    {
        if (!isset($dados['lancamentos']) || !is_array($dados['lancamentos']) || $dados['lancamentos'] === []) {
            throw new InvalidArgumentException('O Gemini não retornou movimentos neste PDF.');
        }
        $lancamentos = [];
        foreach ($dados['lancamentos'] as $item) {
            if (!is_array($item) || !isset($item['data'], $item['descricao'], $item['valor_centavos'])) {
                throw new InvalidArgumentException('Movimento inválido retornado pelo Gemini.');
            }
            $data = ExtratoParser::parseData((string) $item['data']);
            if ($data === null) {
                throw new InvalidArgumentException('Data inválida retornada pelo Gemini.');
            }
            $valor = $item['valor_centavos'];
            if (is_float($valor) || (!is_int($valor) && !(is_string($valor) && preg_match('/^-?\d+$/', $valor) === 1))) {
                throw new InvalidArgumentException('Valor inválido retornado pelo Gemini.');
            }
            $descricao = trim((string) $item['descricao']);
            if ($descricao === '') {
                throw new InvalidArgumentException('Descrição vazia retornada pelo Gemini.');
            }
            $lancamentos[] = [
                'data' => $data,
                'descricao' => $descricao,
                'valor_centavos' => (int) $valor,
                'fitid' => null,
                'saldo_centavos' => null,
            ];
        }
        $saldoInicial = self::saldoOuNull($dados['saldo_inicial_centavos'] ?? null);
        $saldoFinal = self::saldoOuNull($dados['saldo_final_centavos'] ?? null);
        return ExtratoParser::concluir([
            'formato' => 'pdf',
            'data_inicial' => null,
            'data_final' => null,
            'saldo_inicial_centavos' => $saldoInicial,
            'saldo_final_centavos' => $saldoFinal,
            'saldo_inicial_informado' => $saldoInicial !== null,
            'saldo_final_informado' => $saldoFinal !== null,
            'lancamentos' => $lancamentos,
        ]);
    }

    private static function saldoOuNull(mixed $valor): ?int
    {
        if ($valor === null) {
            return null;
        }
        if (is_int($valor)) {
            return $valor;
        }
        if (is_string($valor) && preg_match('/^-?\d+$/', $valor) === 1) {
            return (int) $valor;
        }
        throw new InvalidArgumentException('Saldo inválido retornado pelo Gemini.');
    }
}
