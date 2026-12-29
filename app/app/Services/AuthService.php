<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Mailer;
use App\Repositories\AuthProviderRepository;
use App\Repositories\UserRepository;
use App\Repositories\VerificationTokenRepository;
use DateInterval;
use DateTimeImmutable;
use PDOException;

/**
 * Cadastro/login por e-mail e senha, confirmação de e-mail, reset de
 * senha, fusão com Google e gestão de credenciais ("Meus dados").
 *
 * Confirmação de e-mail BLOQUEIA o acesso: cadastro não faz login e o
 * login por senha é recusado até o link de confirmação ser usado.
 * Contas criadas/vinculadas via Google nascem confirmadas (o Google
 * garante o e-mail verificado).
 */
final class AuthService
{
    public const SENHA_MIN = 8;
    private const TOKEN_CONFIRMACAO_HORAS = 24;

    /** Força mínima de senha nova (espelha o frontend, App.js): devolve a 1ª regra não atendida ou null. */
    private function senhaFraca(string $senha): ?string
    {
        if (strlen($senha) < self::SENHA_MIN) {
            return 'A senha precisa ter ao menos ' . self::SENHA_MIN . ' caracteres.';
        }
        if (!preg_match('/[a-z]/', $senha)) {
            return 'A senha precisa ter pelo menos uma letra minúscula.';
        }
        if (!preg_match('/[A-Z]/', $senha)) {
            return 'A senha precisa ter pelo menos uma letra maiúscula.';
        }
        if (!preg_match('/[0-9]/', $senha)) {
            return 'A senha precisa ter pelo menos um dígito.';
        }
        if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $senha)) {
            return 'A senha precisa ter pelo menos um símbolo (!@#$%^&*(),.?":{}|<>).';
        }
        return null;
    }
    private const TOKEN_RESET_HORAS = 1;

    private UserRepository $users;
    private AuthProviderRepository $providers;
    private VerificationTokenRepository $tokens;

    public function __construct()
    {
        $this->users = new UserRepository();
        $this->providers = new AuthProviderRepository();
        $this->tokens = new VerificationTokenRepository();
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>} */
    public function register(array $input): array
    {
        $nome = trim((string) ($input['nome'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $senha = (string) ($input['senha'] ?? '');
        $confirmacao = (string) ($input['confirmacao'] ?? '');

        $errors = [];
        if ($nome === '') {
            $errors['nome'] = 'Informe seu nome.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Informe um e-mail válido.';
        }
        if (($fraca = $this->senhaFraca($senha)) !== null) {
            $errors['senha'] = $fraca;
        }
        if ($confirmacao !== $senha) {
            $errors['confirmacao'] = 'A confirmação não confere com a senha.';
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'old' => ['nome' => $nome, 'email' => $email]];
        }

        if ($this->users->findByEmail($email) !== null) {
            return ['success' => false, 'errors' => ['email' => 'Já existe uma conta com este e-mail. Faça login.'],
                'old' => ['nome' => $nome, 'email' => $email]];
        }

        try {
            $pdo = Database::connection();
            $pdo->beginTransaction();
            $userId = $this->users->create($nome, $email);
            $this->providers->createLocal($userId, password_hash($senha, PASSWORD_DEFAULT));
            $pdo->commit();
        } catch (PDOException $e) {
            error_log('Falha ao cadastrar usuário: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['email' => 'Não foi possível cadastrar agora. Tente de novo.'],
                'old' => ['nome' => $nome, 'email' => $email]];
        }

        $this->enviarToken($userId, 'confirmacao', $email, self::TOKEN_CONFIRMACAO_HORAS);

        return ['success' => true, 'errors' => [], 'old' => ['user_id' => $userId]];
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>} */
    public function login(array $input): array
    {
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $senha = (string) ($input['senha'] ?? '');

        // Mensagem genérica: não revelar se o e-mail existe na base.
        $erroGenerico = ['success' => false, 'errors' => ['email' => 'E-mail ou senha inválidos.'],
            'old' => ['email' => $email]];

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $senha === '') {
            return $erroGenerico;
        }

        $user = $this->users->findByEmail($email);
        if ($user === null) {
            return $erroGenerico;
        }

        $credential = $this->providers->findLocalByUserId((int) $user['id']);
        if ($credential === null || !password_verify($senha, (string) $credential['senha_hash'])) {
            return $erroGenerico;
        }

        // Senha correta, mas acesso bloqueado até confirmar o e-mail.
        if ($user['email_confirmado_em'] === null) {
            return ['success' => false,
                'errors' => ['email' => 'Confirme seu e-mail antes de entrar. Use o link enviado ao cadastrar ou reenvie a confirmação.'],
                'old' => ['email' => $email]];
        }

        Auth::login((int) $user['id']);
        return ['success' => true, 'errors' => [], 'old' => ['user_id' => (int) $user['id']]];
    }

    /** Reenvia confirmação só se a conta existe e ainda não confirmou. Resposta sempre genérica. */
    public function resendConfirmation(string $email): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $user = $this->users->findByEmail($email);
        if ($user === null || $user['email_confirmado_em'] !== null) {
            return;
        }
        $this->enviarToken((int) $user['id'], 'confirmacao', $email, self::TOKEN_CONFIRMACAO_HORAS);
    }

    /** Confirma o e-mail a partir do token do link. Retorna true se válido e usado. */
    public function confirmEmail(string $token): bool
    {
        $row = $this->tokens->findValid(hash('sha256', $token), 'confirmacao');
        if ($row === null) {
            return false;
        }
        $this->tokens->markUsed((int) $row['id']);
        $this->users->markEmailConfirmed((int) $row['usuario_id']);
        return true;
    }

    /** Envia token de reset sem revelar se o e-mail existe. Sempre "sucesso" na UI. */
    public function requestPasswordReset(string $email): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $user = $this->users->findByEmail($email);
        if ($user === null || $this->providers->findLocalByUserId((int) $user['id']) === null) {
            return;
        }
        $this->enviarToken((int) $user['id'], 'reset_senha', $email, self::TOKEN_RESET_HORAS);
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>} */
    public function resetPassword(string $token, string $senha, string $confirmacao): array
    {
        $errors = [];
        if (($fraca = $this->senhaFraca($senha)) !== null) {
            $errors['senha'] = $fraca;
        }
        if ($confirmacao !== $senha) {
            $errors['confirmacao'] = 'A confirmação não confere com a senha.';
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'old' => ['token' => $token]];
        }

        $row = $this->tokens->findValid(hash('sha256', $token), 'reset_senha');
        if ($row === null) {
            return ['success' => false, 'errors' => ['token' => 'Link inválido ou expirado. Peça um novo.'], 'old' => []];
        }

        $this->tokens->markUsed((int) $row['id']);
        $this->providers->updateLocalPassword((int) $row['usuario_id'], password_hash($senha, PASSWORD_DEFAULT));
        return ['success' => true, 'errors' => [], 'old' => []];
    }

    /**
     * Fusão Google ↔ e-mail/senha (decisão do usuário, 29/12/2026).
     * A troca de código/token do OAuth ainda não foi implementada; este
     * método é a regra de negócio que o callback chamará com o perfil
     * já validado pelo Google. Conta vira uma só, em qualquer direção:
     * e-mail já cadastrado por senha + Google do mesmo endereço = vínculo
     * do subject à conta existente; endereço novo = conta criada confirmada.
     *
     * @param array{sub: string, email: string, nome?: string, email_verificado: bool} $profile
     * @return array{success:bool, errors:array<string,string>, old:array<string,mixed>}
     */
    public function handleGoogleIdentity(array $profile): array
    {
        $subject = trim((string) ($profile['sub'] ?? ''));
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        if ($subject === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || empty($profile['email_verificado'])) {
            return ['success' => false, 'errors' => ['google' => 'Identidade do Google inválida ou e-mail não verificado.'], 'old' => []];
        }

        $google = $this->providers->findGoogleBySubject($subject);
        $user = $this->users->findByEmail($email);

        // Subject já vinculado a OUTRO usuário: conflito, não fundir às cegas.
        if ($google !== null && $user !== null && (int) $google['usuario_id'] !== (int) $user['id']) {
            return ['success' => false, 'errors' => ['google' => 'Este Google já está vinculado a outra conta.'], 'old' => []];
        }
        if ($google !== null && $user === null) {
            return ['success' => false, 'errors' => ['google' => 'Conta do Google inconsistente.'], 'old' => []];
        }

        try {
            $pdo = Database::connection();
            $pdo->beginTransaction();
            if ($user === null) {
                $userId = $this->users->create(trim((string) ($profile['nome'] ?? '')) ?: $email, $email);
                $this->providers->createGoogle($userId, $subject);
            } elseif ($google === null) {
                // Fusão: senha e Google passam a ser a mesma conta.
                $this->providers->createGoogle((int) $user['id'], $subject);
                $userId = (int) $user['id'];
            } else {
                $userId = (int) $user['id'];
            }
            // Google garante e-mail verificado: conta nasce confirmada.
            $this->users->markEmailConfirmed($userId);
            $pdo->commit();
        } catch (PDOException $e) {
            error_log('Falha ao vincular Google: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['google' => 'Não foi possível entrar com o Google agora.'], 'old' => []];
        }

        Auth::login($userId);
        return ['success' => true, 'errors' => [], 'old' => ['user_id' => $userId]];
    }

    /**
     * Vincula o Google a uma conta já autenticada ("Meus dados").
     * Só quando o e-mail da conta é @gmail.com e o perfil do Google tem
     * o mesmo endereço; o subject não pode pertencer a outro usuário.
     */
    public function linkGoogleAccount(int $userId, string $subject, string $googleEmail): array
    {
        $user = $this->users->findById($userId);
        $googleEmail = strtolower(trim($googleEmail));
        if ($user === null || $subject === '' || !GoogleAuthService::isGmailEmail($user['email'])
            || !filter_var($googleEmail, FILTER_VALIDATE_EMAIL) || $googleEmail !== strtolower($user['email'])) {
            return ['success' => false, 'errors' => ['google' => 'Vínculo só é possível para conta @gmail.com com o mesmo e-mail do Google.']];
        }
        $existing = $this->providers->findGoogleBySubject($subject);
        if ($existing !== null && (int) $existing['usuario_id'] !== $userId) {
            return ['success' => false, 'errors' => ['google' => 'Este Google já está vinculado a outra conta.']];
        }
        if ($existing === null) {
            $this->providers->createGoogle($userId, $subject);
        }
        $this->users->markEmailConfirmed($userId);
        return ['success' => true, 'errors' => []];
    }

    /** Define a senha (conta só Google) ou altera (exige a senha atual). */
    public function setOrChangePassword(int $userId, string $senhaAtual, string $novaSenha, string $confirmacao): array
    {
        $errors = [];
        if (($fraca = $this->senhaFraca($novaSenha)) !== null) {
            $errors['nova_senha'] = $fraca;
        }
        if ($confirmacao !== $novaSenha) {
            $errors['confirmacao_senha'] = 'A confirmação não confere com a nova senha.';
        }
        $local = $this->providers->findLocalByUserId($userId);
        if ($local !== null && !password_verify($senhaAtual, (string) $local['senha_hash'])) {
            $errors['senha_atual'] = 'Senha atual incorreta.';
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        $hash = password_hash($novaSenha, PASSWORD_DEFAULT);
        if ($local !== null) {
            $this->providers->updateLocalPassword($userId, $hash);
        } else {
            $this->providers->createLocal($userId, $hash);
        }
        return ['success' => true, 'errors' => []];
    }

    /**
     * Troca o e-mail de registro. Se houver vínculo Google, ele é
     * desvinculado (aviso na tela). O novo e-mail nasce não confirmado
     * e o login fica bloqueado até confirmar; a sessão atual é encerrada
     * pelo controller. Conta sem senha não pode trocar sem definir uma.
     */
    public function changeEmail(int $userId, string $novoEmail, string $senhaAtual, string $novaSenha, string $confirmacaoSenha): array
    {
        $novoEmail = strtolower(trim($novoEmail));
        $user = $this->users->findById($userId);
        $local = $this->providers->findLocalByUserId($userId);
        $errors = [];
        if ($user === null || !filter_var($novoEmail, FILTER_VALIDATE_EMAIL)) {
            $errors['email_novo'] = 'Informe um e-mail válido.';
        } elseif ($novoEmail === strtolower($user['email'])) {
            $errors['email_novo'] = 'Esse já é o seu e-mail atual.';
        } elseif ($this->users->findByEmail($novoEmail) !== null) {
            $errors['email_novo'] = 'Já existe uma conta com este e-mail.';
        }
        if ($local !== null && !password_verify($senhaAtual, (string) $local['senha_hash'])) {
            $errors['senha_atual'] = 'Senha atual incorreta.';
        }
        if ($local === null) {
            if (($fraca = $this->senhaFraca($novaSenha)) !== null) {
                $errors['nova_senha'] = $fraca;
            }
            if ($confirmacaoSenha !== $novaSenha) {
                $errors['confirmacao_senha'] = 'A confirmação não confere com a nova senha.';
            }
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        try {
            $pdo = Database::connection();
            $pdo->beginTransaction();
            if ($this->providers->findGoogleByUserId($userId) !== null) {
                $this->providers->deleteGoogleByUserId($userId);
            }
            if ($local === null) {
                $this->providers->createLocal($userId, password_hash($novaSenha, PASSWORD_DEFAULT));
            }
            $this->users->updateEmail($userId, $novoEmail);
            $pdo->commit();
        } catch (PDOException $e) {
            error_log('Falha ao trocar e-mail: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['email_novo' => 'Não foi possível trocar o e-mail agora.']];
        }

        $this->enviarToken($userId, 'confirmacao', $novoEmail, self::TOKEN_CONFIRMACAO_HORAS);
        return ['success' => true, 'errors' => []];
    }

    /** Desvincula o Google — só com senha local cadastrada. */
    public function unlinkGoogle(int $userId): array
    {
        if ($this->providers->findGoogleByUserId($userId) === null) {
            return ['success' => false, 'errors' => ['google' => 'Nenhum Google vinculado.']];
        }
        if ($this->providers->findLocalByUserId($userId) === null) {
            return ['success' => false, 'errors' => ['google' => 'Cadastre uma senha antes de desvincular o Google.']];
        }
        $this->providers->deleteGoogleByUserId($userId);
        return ['success' => true, 'errors' => []];
    }

    /** Gera token de uso único, grava só o hash e tenta enviar o e-mail (falha não bloqueia). */
    private function enviarToken(int $userId, string $tipo, string $email, int $validadeHoras): void
    {
        $token = bin2hex(random_bytes(32));
        $expiraEm = (new DateTimeImmutable())->add(new DateInterval("PT{$validadeHoras}H"));
        $this->tokens->create($userId, $tipo, hash('sha256', $token), $expiraEm);

        if ($tipo === 'confirmacao') {
            $link = Auth::absoluteUrl('/confirmar-email?token=' . urlencode($token));
            Mailer::send($email, 'Confirme seu e-mail — meu_financeiro',
                '<p>Confirme seu cadastro clicando no link:</p><p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>'
                . '<p>O link vale por ' . $validadeHoras . ' horas e só pode ser usado uma vez.</p>');
        } else {
            $link = Auth::absoluteUrl('/redefinir-senha?token=' . urlencode($token));
            Mailer::send($email, 'Redefinir sua senha — meu_financeiro',
                '<p>Redefina sua senha clicando no link:</p><p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>'
                . '<p>O link vale por ' . $validadeHoras . ' hora(s) e só pode ser usado uma vez. Se não pediu, ignore este e-mail.</p>');
        }
    }
}
