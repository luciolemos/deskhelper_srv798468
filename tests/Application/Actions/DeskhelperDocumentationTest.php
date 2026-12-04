<?php

declare(strict_types=1);

namespace Tests\Application\Actions;

use App\Infrastructure\Persistence\Deskhelper\DeskhelperUserRepository;
use Slim\Exception\HttpNotFoundException;
use Tests\TestCase;

final class DeskhelperDocumentationTest extends TestCase
{
    private const USER_TOPICS = ['guia-usuario', 'abrir-e-acompanhar', 'status-e-prioridades', 'minha-conta', 'perguntas-usuario'];
    private const OPERATOR_TOPICS = ['guia-operador', 'abrir-e-acompanhar', 'fila-e-atribuicoes', 'indicadores-operador', 'atendimento', 'status-e-prioridades', 'minha-conta', 'perguntas-operador'];
    private const LEGACY_TOPICS = ['visao-geral', 'instalacao', 'env', 'banco-de-dados', 'perfis-e-chamados', 'redefinicao-de-senha', 'email', 'manutencao'];

    /** @dataProvider profiles */
    public function testPageAccessMenuAndLandingFollowTheEffectiveProfile(array $roles, string $suffix, ?array $expected): void
    {
        $app = $this->getAppInstance();
        $id = $this->createReader($app, $roles);
        $_SESSION = ['deskhelper_user_id' => $id, 'deskhelper_user_roles' => ['admin']];
        $_ENV['MAILER_DSN'] = 'private-mailer-value-not-for-documentation';
        $_ENV['APP_URL'] = 'https://private-installation.example.test';
        $catalog = require dirname(__DIR__, 3) . '/app/content/documentation.php';
        $allowed = $expected ?? array_keys($catalog);
        $this->assertCount(20, $catalog);

        foreach (['/documentacao', '/guide', '/help'] as $path) {
            $response = $app->handle($this->createRequest('GET', $path));
            $topic = ($path === '/help' ? 'perguntas-' : 'guia-') . $suffix;
            $this->assertSame(302, $response->getStatusCode());
            $this->assertSame('/deskhelper/documentacao/' . $topic, $response->getHeaderLine('Location'));
        }
        foreach ($catalog as $topic => $page) {
            $response = $app->handle($this->createRequest('GET', '/documentacao/' . $topic));
            if (!in_array($topic, $allowed, true)) {
                $this->assertSame(302, $response->getStatusCode(), $topic);
                $this->assertSame('/deskhelper/app', $response->getHeaderLine('Location'));
                $this->assertStringNotContainsString('documentation-summary-title', (string) $response->getBody());
                continue;
            }
            $this->assertSame(200, $response->getStatusCode(), $topic);
            $html = (string) $response->getBody();
            $this->assertStringContainsString($page['title'], $html);
            $this->assertStringNotContainsString($_ENV['MAILER_DSN'], $html);
            $this->assertStringNotContainsString($_ENV['APP_URL'], $html);
            $this->assertStringContainsString('value="' . $_SESSION['csrf_token'] . '"', $html);
            $xpath = $this->xpath($html);
            $links = $xpath->query('//*[@id="deskhelper-documentation-items"]/a');
            $menuTopics = [];
            foreach ($links as $link) {
                $menuTopics[] = basename($link->getAttribute('href'));
            }
            $this->assertEqualsCanonicalizing($allowed, $menuTopics);
            $this->assertSame('guia-' . $suffix, $menuTopics[0]);
            $active = $xpath->query('//*[@id="deskhelper-documentation-items"]/a[@aria-current="page"]');
            $this->assertCount(1, $active);
            $this->assertSame('/deskhelper/documentacao/' . $topic, $active->item(0)->getAttribute('href'));
            $summary = $xpath->query('//nav[@aria-labelledby="documentation-summary-title"]//a');
            $this->assertGreaterThanOrEqual(3, $summary->length, $topic);
            foreach ($summary as $link) {
                $anchor = substr($link->getAttribute('href'), 1);
                $headings = $xpath->query('//article//h2[@id="' . $anchor . '"]');
                $this->assertCount(1, $headings);
                $this->assertSame($link->textContent, $headings->item(0)->textContent);
            }
            foreach ($xpath->query('//article//a[@href]') as $link) {
                $href = $link->getAttribute('href');
                if (preg_match('/^[a-z0-9-]+$/', $href)) {
                    $this->assertContains($href, $allowed, $topic . ' has an inaccessible documentation link');
                }
            }
        }
        foreach (array_merge(['/admin/documentacao'], array_map(static fn ($topic) => '/admin/documentacao/' . $topic, self::LEGACY_TOPICS)) as $path) {
            $response = $app->handle($this->createRequest('GET', $path));
            $this->assertSame(302, $response->getStatusCode());
            $destination = $suffix === 'administrador'
                ? '/deskhelper/documentacao/' . ($path === '/admin/documentacao' ? 'guia-administrador' : basename($path))
                : '/deskhelper/app';
            $this->assertSame($destination, $response->getHeaderLine('Location'));
        }
    }

    public static function profiles(): array
    {
        return [
            'user' => [['user'], 'usuario', self::USER_TOPICS],
            'operator' => [['operator'], 'operador', self::OPERATOR_TOPICS],
            'admin' => [['admin'], 'administrador', null],
            'user and operator' => [['user', 'operator'], 'operador', self::OPERATOR_TOPICS],
            'all roles' => [['user', 'operator', 'admin'], 'administrador', null],
        ];
    }

    /** @dataProvider deniedAccounts */
    public function testDocumentationRequiresAnActiveServiceDeskAccount(string $state): void
    {
        $app = $this->getAppInstance();
        $_SESSION = $state === 'legacy' ? ['is_admin' => true] : [];
        if (in_array($state, ['pending', 'disabled', 'rejected'], true)) {
            $users = $app->getContainer()->get(DeskhelperUserRepository::class);
            $id = $this->createReader($app, ['admin'], $state !== 'pending');
            if ($state !== 'pending') {
                $users->updateUserStatus($id, $state);
            }
            $_SESSION = ['deskhelper_user_id' => $id, 'deskhelper_user_roles' => ['admin']];
        }
        foreach (['/documentacao', '/guide', '/help', '/documentacao/minha-conta', '/documentacao/guia-operador', '/documentacao/env', '/admin/documentacao', '/admin/documentacao/env'] as $path) {
            $response = $app->handle($this->createRequest('GET', $path));
            $this->assertSame(302, $response->getStatusCode());
            $this->assertSame('/deskhelper/login', $response->getHeaderLine('Location'));
            $this->assertStringNotContainsString('documentation-summary-title', (string) $response->getBody());
        }
    }

    public static function deniedAccounts(): array
    {
        return [['guest'], ['legacy'], ['pending'], ['disabled'], ['rejected']];
    }

    public function testProfileChangesImmediatelyUpdatePermissionsAndMenus(): void
    {
        $app = $this->getAppInstance();
        $users = $app->getContainer()->get(DeskhelperUserRepository::class);
        $id = $this->createReader($app, ['operator']);
        $_SESSION = ['deskhelper_user_id' => $id];
        $this->assertSame(302, $app->handle($this->createRequest('GET', '/documentacao/env'))->getStatusCode());
        $users->replaceRoles($id, ['admin']);
        $this->assertSame(200, $app->handle($this->createRequest('GET', '/documentacao/env'))->getStatusCode());
        $users->replaceRoles($id, ['user']);
        // The same app/session must stop serving technical content immediately.
        $this->assertSame(302, $app->handle($this->createRequest('GET', '/documentacao/env'))->getStatusCode());
        $response = $app->handle($this->createRequest('GET', '/documentacao/guia-usuario'));
        $this->assertSame(200, $response->getStatusCode());
        $xpath = $this->xpath((string) $response->getBody());
        $menu = $xpath->query('//*[@id="deskhelper-documentation-items"]/a');
        $this->assertCount(count(self::USER_TOPICS), $menu);
        $this->assertSame('/deskhelper/documentacao/guia-usuario', $menu->item(0)->getAttribute('href'));
        $users->updateUserStatus($id, 'disabled');
        $response = $app->handle($this->createRequest('GET', '/documentacao/minha-conta'));
        $this->assertSame('/deskhelper/login', $response->getHeaderLine('Location'));
    }

    public function testLinksRespectRootDeployment(): void
    {
        $_ENV['APP_BASE_PATH'] = '';
        $_SESSION = ['deskhelper_user_id' => 1];
        $originalServer = $_SERVER;
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        try {
            $app = $this->getAppInstance();
            $response = $app->handle($this->createRequest('GET', '/guide'));
            $this->assertSame('/documentacao/guia-administrador', $response->getHeaderLine('Location'));
            $response = $app->handle($this->createRequest('GET', '/admin/documentacao/env'));
            $this->assertSame('/documentacao/env', $response->getHeaderLine('Location'));
            $response = $app->handle($this->createRequest('GET', '/documentacao/env'));
            $this->assertSame(200, $response->getStatusCode());
            $this->assertStringContainsString('href="/documentacao/env"', (string) $response->getBody());
            $this->assertStringNotContainsString('href="/deskhelper/documentacao/', (string) $response->getBody());
        } finally {
            $_SERVER = $originalServer;
        }
    }

    /** @dataProvider unknownTopics */
    public function testUnknownTopicsCannotSelectArbitraryFiles(string $path): void
    {
        $_SESSION = ['deskhelper_user_id' => 1];
        $this->expectException(HttpNotFoundException::class);
        $this->getAppInstance()->handle($this->createRequest('GET', $path));
    }

    public static function unknownTopics(): array
    {
        return [['/documentacao/.env'], ['/documentacao/missing-page'], ['/admin/documentacao/.env']];
    }

    private function createReader($app, array $roles, bool $active = true): int
    {
        $users = $app->getContainer()->get(DeskhelperUserRepository::class);
        $id = $users->createPendingUser(['name' => 'Leitor de teste', 'email' => 'reader@example.test', 'password' => 'test-password', 'sector' => 'TI']);
        if ($active) {
            $users->approveUser($id, 1, $roles);
        }
        return $id;
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        return new \DOMXPath($document);
    }
}
