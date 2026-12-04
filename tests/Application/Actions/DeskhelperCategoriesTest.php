<?php

declare(strict_types=1);

namespace Tests\Application\Actions;

use App\Infrastructure\Persistence\Deskhelper\DeskhelperTicketRepository;
use App\Infrastructure\Persistence\Deskhelper\DeskhelperUserRepository;
use PDO;
use Tests\TestCase;

final class DeskhelperCategoriesTest extends TestCase
{
    private function signInAsAdmin(): void
    {
        $_SESSION = ['deskhelper_user_id' => 1, 'deskhelper_user_roles' => ['admin'], 'csrf_token' => 'category-csrf'];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'csrf_token' => 'category-csrf', 'label' => 'Telefonia e comunicação', 'sort_order' => '65', 'active' => '1',
        ], $overrides);
    }

    public function testAdminCanCreateCategoryAndUseItInANewTicket(): void
    {
        $this->signInAsAdmin();
        $app = $this->getAppInstance();
        $response = $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($this->payload()));

        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/deskhelper/admin/categories?view=list&q=' . rawurlencode('Telefonia e comunicação'), $response->getHeaderLine('Location'));
        $this->assertSame('Categoria criada com sucesso.', $_SESSION['deskhelper_flash']);
        $pdo = $app->getContainer()->get(PDO::class);
        $category = $pdo->query("SELECT * FROM ticket_categories WHERE slug = 'telefonia-e-comunicacao'")->fetch();
        $this->assertIsArray($category);
        $this->assertSame('Telefonia e comunicação', $category['label']);
        $this->assertSame(65, (int) $category['sort_order']);
        $this->assertSame(1, (int) $category['active']);

        // A new application bootstrap must preserve custom categories.
        $app = $this->getAppInstance();
        $page = $app->handle($this->createRequest('GET', '/deskhelper/tickets/new'));
        $this->assertStringContainsString('>Telefonia e comunicação</option>', (string) $page->getBody());
        $response = $app->handle($this->createRequest('POST', '/deskhelper/tickets/new')->withParsedBody([
            'csrf_token' => 'category-csrf', 'title' => 'Ramal sem sinal', 'description' => 'O telefone não recebe chamadas.',
            'category_id' => (string) $category['id'], 'request_sector' => '1ª Seção', 'priority' => 'medium',
        ]));
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame((int) $category['id'], (int) $pdo->query("SELECT category_id FROM tickets WHERE title = 'Ramal sem sinal'")->fetchColumn());
    }

    public function testInactiveCategoryIsSavedButNotOfferedForNewTickets(): void
    {
        $this->signInAsAdmin();
        $app = $this->getAppInstance();
        $response = $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($this->payload(['active' => '0'])));
        $this->assertSame(303, $response->getStatusCode());
        $pdo = $app->getContainer()->get(PDO::class);
        $this->assertSame(0, (int) $pdo->query("SELECT active FROM ticket_categories WHERE slug = 'telefonia-e-comunicacao'")->fetchColumn());
        $tickets = $app->getContainer()->get(DeskhelperTicketRepository::class);
        $this->assertNotContains('telefonia-e-comunicacao', array_column($tickets->getCategories(), 'slug'));
        $this->assertContains('telefonia-e-comunicacao', array_column($tickets->getAllCategories(), 'slug'));
        $page = $app->handle($this->createRequest('GET', '/deskhelper/tickets/new'));
        $this->assertStringNotContainsString('>Telefonia e comunicação</option>', (string) $page->getBody());
    }

    /** @dataProvider duplicateNames */
    public function testDuplicateCategoriesAreRejectedAndFormValuesArePreserved(string $name): void
    {
        $this->signInAsAdmin();
        $app = $this->getAppInstance();
        $pdo = $app->getContainer()->get(PDO::class);
        $before = $pdo->query('SELECT * FROM ticket_categories ORDER BY id')->fetchAll();
        $response = $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($this->payload([
            'label' => $name, 'sort_order' => '77', 'active' => '0',
        ])));

        $this->assertSame(422, $response->getStatusCode());
        $body = (string) $response->getBody();
        $this->assertStringContainsString('Já existe uma categoria com esse nome ou um nome equivalente.', $body);
        $this->assertStringContainsString('value="' . trim($name) . '"', $body);
        $this->assertStringContainsString('value="77"', $body);
        $this->assertMatchesRegularExpression('/<option value="0"\s+selected>Não<\/option>/', $body);
        $this->assertSame($before, $pdo->query('SELECT * FROM ticket_categories ORDER BY id')->fetchAll());
    }

    public function duplicateNames(): array
    {
        return [['Impressão'], [' IMPRESSAO '], ["Impressa\u{0303}o"]];
    }

    public function testRenamedCategoryAndRepeatedSubmissionCannotCreateDuplicates(): void
    {
        $this->signInAsAdmin();
        $app = $this->getAppInstance();
        $tickets = $app->getContainer()->get(DeskhelperTicketRepository::class);
        $tickets->updateCategory((int) $tickets->getAllCategories()[0]['id'], 'Telefonia e comunicação', 65, true);
        $pdo = $app->getContainer()->get(PDO::class);
        $before = (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn();
        $response = $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($this->payload()));
        $this->assertSame(422, $response->getStatusCode());

        $data = $this->payload(['label' => 'Videoconferência']);
        $this->assertSame(303, $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($data))->getStatusCode());
        $this->assertSame(422, $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($data))->getStatusCode());
        $this->assertSame($before + 1, (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn());
    }

    /** @dataProvider invalidFields */
    public function testInvalidInputDoesNotCreateACategory(array $overrides, string $error): void
    {
        $this->signInAsAdmin();
        $app = $this->getAppInstance();
        $pdo = $app->getContainer()->get(PDO::class);
        $before = (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn();
        $response = $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($this->payload($overrides)));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString($error, (string) $response->getBody());
        $this->assertSame($before, (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn());
    }

    public function invalidFields(): array
    {
        return [
            [['label' => '  '], 'Informe um nome de categoria'],
            [['label' => str_repeat('á', 81)], 'Informe um nome de categoria'],
            [['label' => ['invalid']], 'Informe um nome de categoria'],
            [['label' => '---'], 'Informe um nome válido'],
            [['sort_order' => '0'], 'A ordem deve ser um número inteiro'],
            [['sort_order' => '-5'], 'A ordem deve ser um número inteiro'],
            [['sort_order' => '1.5'], 'A ordem deve ser um número inteiro'],
            [['sort_order' => 'abc'], 'A ordem deve ser um número inteiro'],
            [['active' => 'yes'], 'Selecione se a categoria ficará ativa'],
        ];
    }

    /** @dataProvider invalidCsrfTokens */
    public function testCreationRequiresAValidCsrfToken(?string $token): void
    {
        $this->signInAsAdmin();
        $app = $this->getAppInstance();
        $pdo = $app->getContainer()->get(PDO::class);
        $before = (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn();
        $response = $app->handle($this->createRequest('POST', '/deskhelper/admin/categories/new')->withParsedBody($this->payload(['csrf_token' => $token])));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('A sessão do formulário expirou.', (string) $response->getBody());
        $this->assertSame($before, (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn());
    }

    public function invalidCsrfTokens(): array
    {
        return [[null], ['wrong-token']];
    }

    /** @dataProvider nonAdminRoles */
    public function testCreationPageAndDirectPostAreRestrictedToAdministrators(?string $role): void
    {
        $app = $this->getAppInstance();
        $pdo = $app->getContainer()->get(PDO::class);
        if ($role !== null) {
            $users = $app->getContainer()->get(DeskhelperUserRepository::class);
            $id = $users->createPendingUser(['name' => 'Teste', 'email' => 'category-role@example.test', 'password' => 'test-password']);
            $users->approveUser($id, 1, [$role]);
            $_SESSION = ['deskhelper_user_id' => $id, 'deskhelper_user_roles' => [$role], 'csrf_token' => 'category-csrf'];
        }
        $before = (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn();
        foreach (['GET', 'POST'] as $method) {
            $response = $app->handle($this->createRequest($method, '/deskhelper/admin/categories/new')->withParsedBody($this->payload()));
            $this->assertSame(302, $response->getStatusCode());
            $this->assertSame($role === null ? '/deskhelper/login' : '/deskhelper/app', $response->getHeaderLine('Location'));
        }
        $this->assertSame($before, (int) $pdo->query('SELECT COUNT(*) FROM ticket_categories')->fetchColumn());
    }

    public function nonAdminRoles(): array
    {
        return [[null], ['user'], ['operator']];
    }
}
