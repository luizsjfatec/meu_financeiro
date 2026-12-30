<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Auth;
use App\Services\AuthService;
use Tests\Support\TestCaseBase;

/**
 * Núcleo de AuthService contra o Postgres real: cadastro, login bloqueado
 * até confirmar o e-mail, tokens de uso único (só hash), fusão com
 * Google em qualquer direção e "Meus dados".
 */
final class AuthServiceTest extends TestCaseBase
{
    private const SENHA_VALIDA = 'Senha@123';
    private const SENHA_NOVA = 'NovaSenha@456';

    private AuthService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AuthService();
    }

    private function cadastrar(string $email = 'user@teste.local', string $senha = self::SENHA_VALIDA): array
    {
        return $this->service->register([
            'nome' => 'Usuário Teste',
            'email' => $email,
            'senha' => $senha,
            'confirmacao' => $senha,
        ]);
    }

    public function testRegisterValidoCriaContaNaoConfirmadaETokenDeConfirmacao(): void
    {
        $resultado = $this->cadastrar();

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $userId = (int) $resultado['old']['user_id'];
        $row = $this->pdo()->query("SELECT * FROM usuarios WHERE id = {$userId}")->fetch();
        $this->assertNotFalse($row);
        $this->assertNull($row['email_confirmado_em']);
        $this->assertSame('user@teste.local', $row['email']);

        $tokens = $this->pdo()->query("SELECT * FROM tokens_verificacao WHERE usuario_id = {$userId}")->fetchAll();
        $this->assertCount(1, $tokens);
        $this->assertSame('confirmacao', $tokens[0]['tipo']);
        $this->assertNull($tokens[0]['usado_em']);
        // Só o hash é gravado: o hash nunca é um token legível de 64 hex
        // gerado por bin2hex(random_bytes(32)) — aqui só conferimos que
        // não há texto claro de 64 caracteres além do hash em si.
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $tokens[0]['token_hash']);
        $this->assertGreaterThan(time(), strtotime((string) $tokens[0]['expira_em']));
    }

    public function testRegisterRejeitaSenhasFracas(): void
    {
        foreach (['curta1!', 'minuscula@123', 'MAIUSCULA@123', 'SemDigito@abc', 'SemSimbolo123'] as $fraca) {
            $resultado = $this->service->register([
                'nome' => 'Usuário Teste', 'email' => 'u@teste.local',
                'senha' => $fraca, 'confirmacao' => $fraca,
            ]);
            $this->assertFalse($resultado['success'], "senha '{$fraca}' deveria ser recusada");
            $this->assertArrayHasKey('senha', $resultado['errors']);
        }
    }

    public function testRegisterValidaNomeEmailEConfirmacao(): void
    {
        $resultado = $this->service->register([
            'nome' => '', 'email' => 'nao-e-email',
            'senha' => self::SENHA_VALIDA, 'confirmacao' => 'Outra@123',
        ]);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('nome', $resultado['errors']);
        $this->assertArrayHasKey('email', $resultado['errors']);
        $this->assertArrayHasKey('confirmacao', $resultado['errors']);
    }

    public function testRegisterDuplicadoSemDistinguirMaiusculas(): void
    {
        $this->assertTrue($this->cadastrar('User@Teste.local')['success']);

        $resultado = $this->cadastrar('user@teste.local');

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('email', $resultado['errors']);
    }

    public function testLoginBloqueadoAteConfirmarEmail(): void
    {
        $this->cadastrar();

        $resultado = $this->service->login(['email' => 'user@teste.local', 'senha' => self::SENHA_VALIDA]);

        $this->assertFalse($resultado['success']);
        $this->assertStringContainsString('Confirme seu e-mail', $resultado['errors']['email']);
        $this->assertNull(Auth::userId());
    }

    public function testLoginComSenhaErradaOuEmailInexistenteTemMensagemGenerica(): void
    {
        $userId = $this->criarUsuario('user@teste.local');
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:id, 'local', :hash)")
            ->execute(['id' => $userId, 'hash' => password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT)]);

        $errada = $this->service->login(['email' => 'user@teste.local', 'senha' => 'Errada@123']);
        $inexistente = $this->service->login(['email' => 'ninguem@teste.local', 'senha' => self::SENHA_VALIDA]);

        $this->assertFalse($errada['success']);
        $this->assertFalse($inexistente['success']);
        $this->assertSame($errada['errors'], $inexistente['errors']);
    }

    public function testConfirmarEmailComTokenValidoDesbloqueiaLoginEUsaUmaVez(): void
    {
        $userId = $this->criarUsuario('user@teste.local', confirmado: false);
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:id, 'local', :hash)")
            ->execute(['id' => $userId, 'hash' => password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT)]);
        $this->criarTokenValido($userId, 'confirmacao', 'token-confirmacao-1');

        $this->assertTrue($this->service->confirmEmail('token-confirmacao-1'));
        $this->assertFalse($this->service->confirmEmail('token-confirmacao-1'), 'token de uso único');
        $this->assertFalse($this->service->confirmEmail('token-inexistente'));

        $login = $this->service->login(['email' => 'user@teste.local', 'senha' => self::SENHA_VALIDA]);
        $this->assertTrue($login['success'], json_encode($login));
        $this->assertSame($userId, Auth::userId());
    }

    public function testResetPasswordComTokenValidoTrocaASenha(): void
    {
        $userId = $this->criarUsuario('user@teste.local');
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:id, 'local', :hash)")
            ->execute(['id' => $userId, 'hash' => password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT)]);
        $this->criarTokenValido($userId, 'reset_senha', 'token-reset-1');

        $this->assertTrue($this->service->resetPassword('token-reset-1', self::SENHA_NOVA, self::SENHA_NOVA)['success']);
        $this->assertFalse($this->service->resetPassword('token-reset-1', self::SENHA_NOVA, self::SENHA_NOVA)['success']);
        $this->assertArrayHasKey('token', $this->service->resetPassword('token-errado', self::SENHA_NOVA, self::SENHA_NOVA)['errors']);

        $this->assertFalse($this->service->login(['email' => 'user@teste.local', 'senha' => self::SENHA_VALIDA])['success']);
        $this->assertTrue($this->service->login(['email' => 'user@teste.local', 'senha' => self::SENHA_NOVA])['success']);
    }

    public function testHandleGoogleIdentityCriaContaConfirmada(): void
    {
        $resultado = $this->service->handleGoogleIdentity([
            'sub' => 'google-sub-1', 'email' => 'novo@gmail.com',
            'nome' => 'Novo Usuário', 'email_verificado' => true,
        ]);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $row = $this->pdo()->query("SELECT * FROM usuarios WHERE id = {$resultado['old']['user_id']}")->fetch();
        $this->assertNotNull($row['email_confirmado_em']);
        $this->assertSame('Novo Usuário', $row['nome']);
        $cred = $this->pdo()->query("SELECT * FROM credenciais WHERE usuario_id = {$resultado['old']['user_id']}")->fetch();
        $this->assertSame('google', $cred['provider']);
        $this->assertSame('google-sub-1', $cred['google_subject']);
    }

    public function testHandleGoogleIdentityFundeComContaPorSenhaExistente(): void
    {
        $this->cadastrar('user@gmail.com');
        $userId = (int) $this->pdo()->query("SELECT id FROM usuarios WHERE email = 'user@gmail.com'")->fetchColumn();

        $resultado = $this->service->handleGoogleIdentity([
            'sub' => 'google-sub-2', 'email' => 'user@gmail.com',
            'nome' => 'Usuário Teste', 'email_verificado' => true,
        ]);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $this->assertSame($userId, $resultado['old']['user_id'], 'fusão deve manter a conta existente');
        $this->assertSame(2, (int) $this->pdo()->query("SELECT COUNT(*) FROM credenciais WHERE usuario_id = {$userId}")->fetchColumn());
    }

    public function testHandleGoogleIdentityRecusaEmailNaoVerificadoEConflito(): void
    {
        $this->assertFalse($this->service->handleGoogleIdentity([
            'sub' => 's1', 'email' => 'x@gmail.com', 'email_verificado' => false,
        ])['success']);

        $this->service->handleGoogleIdentity(['sub' => 's1', 'email' => 'a@gmail.com', 'email_verificado' => true]);
        $conflito = $this->service->handleGoogleIdentity(['sub' => 's1', 'email' => 'b@gmail.com', 'email_verificado' => true]);
        $this->assertFalse($conflito['success']);
        $this->assertArrayHasKey('google', $conflito['errors']);
    }

    public function testLinkGoogleAccountSoGmailComMesmoEmail(): void
    {
        $userId = $this->criarUsuario('user@gmail.com');
        $this->assertTrue($this->service->linkGoogleAccount($userId, 'sub-1', 'user@gmail.com')['success']);
        // Idempotente: vincular de novo o mesmo subject não duplica.
        $this->assertTrue($this->service->linkGoogleAccount($userId, 'sub-1', 'user@gmail.com')['success']);
        $this->assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM credenciais WHERE usuario_id = {$userId} AND provider = 'google'")->fetchColumn());

        $outro = $this->criarUsuario('outro@gmail.com');
        $this->assertFalse($this->service->linkGoogleAccount($outro, 'sub-1', 'outro@gmail.com')['success']);

        $naoGmail = $this->criarUsuario('user@empresa.com');
        $this->assertFalse($this->service->linkGoogleAccount($naoGmail, 'sub-2', 'user@empresa.com')['success']);
        $this->assertFalse($this->service->linkGoogleAccount($userId, 'sub-3', 'outro@gmail.com')['success']);
    }

    public function testSetOrChangePasswordDefineParaContaSoGoogleEEExigeAtualParaContaComSenha(): void
    {
        $googleOnly = $this->criarUsuario('google@gmail.com');
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, google_subject) VALUES (:id, 'google', :sub)")
            ->execute(['id' => $googleOnly, 'sub' => 'sub-google-only']);
        $this->assertTrue($this->service->setOrChangePassword($googleOnly, '', self::SENHA_NOVA, self::SENHA_NOVA)['success']);

        $comSenha = $this->criarUsuario('local@teste.local');
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:id, 'local', :hash)")
            ->execute(['id' => $comSenha, 'hash' => password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT)]);
        $this->assertArrayHasKey('senha_atual', $this->service->setOrChangePassword($comSenha, 'Errada@123', self::SENHA_NOVA, self::SENHA_NOVA)['errors']);
        $this->assertTrue($this->service->setOrChangePassword($comSenha, self::SENHA_VALIDA, self::SENHA_NOVA, self::SENHA_NOVA)['success']);
    }

    public function testChangeEmailDesvinculaGoogleENasceNaoConfirmado(): void
    {
        $userId = $this->criarUsuario('antigo@gmail.com');
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:id, 'local', :hash)")
            ->execute(['id' => $userId, 'hash' => password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT)]);
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, google_subject) VALUES (:id, 'google', :sub)")
            ->execute(['id' => $userId, 'sub' => 'sub-antigo']);

        $resultado = $this->service->changeEmail($userId, 'novo@teste.local', self::SENHA_VALIDA, '', '');

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $row = $this->pdo()->query("SELECT * FROM usuarios WHERE id = {$userId}")->fetch();
        $this->assertSame('novo@teste.local', $row['email']);
        $this->assertNull($row['email_confirmado_em']);
        $this->assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM credenciais WHERE usuario_id = {$userId} AND provider = 'google'")->fetchColumn());
        $this->assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM tokens_verificacao WHERE usuario_id = {$userId} AND tipo = 'confirmacao'")->fetchColumn());
    }

    public function testChangeEmailRecusaEmailExistenteOuIgualAoAtual(): void
    {
        $userId = $this->criarUsuario('atual@teste.local');
        $this->criarUsuario('ocupado@teste.local');
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:id, 'local', :hash)")
            ->execute(['id' => $userId, 'hash' => password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT)]);

        $this->assertArrayHasKey('email_novo', $this->service->changeEmail($userId, 'ocupado@teste.local', self::SENHA_VALIDA, '', '')['errors']);
        $this->assertArrayHasKey('email_novo', $this->service->changeEmail($userId, 'atual@teste.local', self::SENHA_VALIDA, '', '')['errors']);
        $this->assertArrayHasKey('senha_atual', $this->service->changeEmail($userId, 'livre@teste.local', 'Errada@123', '', '')['errors']);
    }

    public function testUnlinkGoogleExigeSenhaLocal(): void
    {
        $googleOnly = $this->criarUsuario('google@gmail.com');
        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, google_subject) VALUES (:id, 'google', :sub)")
            ->execute(['id' => $googleOnly, 'sub' => 'sub-sem-senha']);
        $this->assertFalse($this->service->unlinkGoogle($googleOnly)['success']);

        $this->pdo()->prepare("INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:id, 'local', :hash)")
            ->execute(['id' => $googleOnly, 'hash' => password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT)]);
        $this->assertTrue($this->service->unlinkGoogle($googleOnly)['success']);
        $this->assertFalse($this->service->unlinkGoogle($googleOnly)['success'], 'sem Google vinculado');
    }
}
