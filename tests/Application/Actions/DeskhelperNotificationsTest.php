<?php

declare(strict_types=1);

namespace Tests\Application\Actions;

use App\Infrastructure\Persistence\Deskhelper\DeskhelperTicketRepository;
use App\Infrastructure\Persistence\Deskhelper\DeskhelperUserRepository;
use Slim\Views\Twig;
use Tests\TestCase;

final class DeskhelperNotificationsTest extends TestCase
{
    private function ticket(DeskhelperTicketRepository $tickets, string $status = 'open', string $priority = 'high', int $assigned = 0, int $owner = 1): int
    {
        $id = $tickets->createTicket($owner, [
            'title' => 'Notificação ' . $status . ' ' . $priority,
            'description' => 'Cenário de teste de pendências.',
            'request_sector' => 'NPOR',
            'category_id' => $tickets->getCategories()[0]['id'],
            'priority' => $priority,
        ]);
        $tickets->updateTicketWorkflow($id, 1, ['status' => $status, 'assigned_to_user_id' => $assigned]);
        return $id;
    }

    private function user(DeskhelperUserRepository $users, string $email): int
    {
        return $users->createPendingUser([
            'name' => 'Cadastro de teste', 'email' => $email, 'password' => 'test-password',
        ]);
    }

    private function render(array $query = [], string $path = '/tickets'): array
    {
        $app = $this->getAppInstance();
        $response = $app->handle($this->createRequest('GET', $path)->withQueryParams($query));
        $this->assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        return [
            $app->getContainer()->get(Twig::class)->getEnvironment()->getGlobals()['deskhelper_admin_notifications'],
            new \DOMXPath($document),
            $html,
        ];
    }

    public function testCountsDeduplicateTicketsAndMatchEachAlertDestination(): void
    {
        $container = $this->getAppInstance()->getContainer();
        $tickets = $container->get(DeskhelperTicketRepository::class);
        $users = $container->get(DeskhelperUserRepository::class);
        $shared = $this->ticket($tickets);
        $open = $this->ticket($tickets, 'open', 'medium', 1);
        $high = $this->ticket($tickets, 'in_progress', 'high', 1);
        $unassigned = $this->ticket($tickets, 'in_progress', 'low');
        $this->ticket($tickets, 'in_progress', 'medium', 1);
        foreach (['resolved', 'closed', 'cancelled'] as $status) {
            $this->ticket($tickets, $status);
        }
        $this->user($users, 'pending@example.test');
        foreach (['rejected', 'disabled', 'active'] as $status) {
            $id = $this->user($users, $status . '@example.test');
            $users->updateUserStatus($id, $status);
        }

        $this->assertSame(['total' => 4, 'open' => 2, 'unassigned' => 2, 'high' => 2], $tickets->getAdminNotificationSummary());
        $_SESSION = ['deskhelper_user_id' => 1];
        [$summary, $xpath] = $this->render(['view' => 'list']);
        $this->assertSame(5, $summary['total']);
        $this->assertSame(4, $summary['tickets']);
        $this->assertSame(1, $summary['pending_users']);
        $this->assertTrue($summary['overlapping']);
        $this->assertSame('critical', $summary['severity']);
        $this->assertSame(['critical', 'warning', 'info', 'neutral'], array_column($summary['items'], 'severity'));
        $this->assertSame('5', $xpath->evaluate('string(//span[@class="db-notification-badge"])'));

        foreach ($summary['items'] as $item) {
            $parts = parse_url($item['url']);
            parse_str($parts['query'], $query);
            if ($parts['path'] === '/deskhelper/tickets') {
                $found = $tickets->getTicketsForUser(1, ['admin'], $query);
                $this->assertCount($item['count'], $found);
                $expected = match ($item['severity']) {
                    'critical' => [$shared, $high],
                    'warning' => [$shared, $unassigned],
                    default => [$shared, $open],
                };
                $this->assertEqualsCanonicalizing($expected, array_column($found, 'id'));
                [, , $html] = $this->render($query, $parts['path']);
                $this->assertStringContainsString('1-2 de 2 ticket(s)', $html);
            } else {
                [, , $html] = $this->render($query, $parts['path']);
                $this->assertStringContainsString('pending@example.test', $html);
                $this->assertStringNotContainsString('rejected@example.test', $html);
                $this->assertStringNotContainsString('disabled@example.test', $html);
            }
        }
    }

    public function testSeverityAndVisibleAlertsFollowWorkflowAndApprovalOnNextPage(): void
    {
        $container = $this->getAppInstance()->getContainer();
        $tickets = $container->get(DeskhelperTicketRepository::class);
        $users = $container->get(DeskhelperUserRepository::class);
        $ticket = $this->ticket($tickets);
        $pending = $this->user($users, 'approval@example.test');
        $_SESSION = ['deskhelper_user_id' => 1];
        [$summary] = $this->render();
        $this->assertSame(2, $summary['total']);
        $this->assertSame('critical', $summary['severity']);

        $tickets->updateTicketWorkflow($ticket, 1, ['status' => 'resolved']);
        [$summary, $xpath] = $this->render();
        $this->assertSame(1, $summary['total']);
        $this->assertSame('warning', $summary['severity']);
        $this->assertSame(['info'], array_column($summary['items'], 'severity'));
        $this->assertSame(1, $xpath->query('//a[@class="db-notification-item"]')->length);

        $users->approveUser($pending, 1, ['user']);
        [$summary, $xpath, $html] = $this->render();
        $this->assertSame(0, $summary['total']);
        $this->assertSame('neutral', $summary['severity']);
        $this->assertSame([], $summary['items']);
        $this->assertSame(0, $xpath->query('//span[@class="db-notification-badge"]')->length);
        $this->assertStringContainsString('Nenhuma pendência no momento.', $html);
        $this->assertSame(2, $xpath->query('//a[@class="db-notification-footer"]')->length);

        $normal = $this->ticket($tickets, 'in_progress', 'medium');
        [$summary] = $this->render();
        $this->assertSame('warning', $summary['severity']);
        $this->assertSame(['warning'], array_column($summary['items'], 'severity'));
        $tickets->updateTicketWorkflow($normal, 1, ['assigned_to_user_id' => 1]);
        [$summary] = $this->render();
        $this->assertSame(0, $summary['total']);
    }

    public function testUnassignedActiveFilterSurvivesFormsSortingAndPagination(): void
    {
        $tickets = $this->getAppInstance()->getContainer()->get(DeskhelperTicketRepository::class);
        for ($i = 0; $i < 6; $i++) {
            $this->ticket($tickets, $i % 2 === 0 ? 'open' : 'in_progress', 'medium');
        }
        $this->ticket($tickets, 'closed');
        $this->ticket($tickets, 'open', 'high', 1);
        $_SESSION = ['deskhelper_user_id' => 1];
        $query = ['view' => 'list', 'status' => 'active', 'assigned' => 'unassigned', 'per_page' => '5'];
        [, $xpath, $html] = $this->render($query);
        $this->assertStringContainsString('1-5 de 6 ticket(s)', $html);
        $this->assertSame('active', $xpath->evaluate('string(//form[@id="tickets-filters"]//select[@name="status"]/option[@selected]/@value)'));
        $this->assertSame('unassigned', $xpath->evaluate('string(//form[@id="tickets-filters"]//select[@name="assigned"]/option[@selected]/@value)'));
        $this->assertSame('unassigned', $xpath->evaluate('string(//form[.//select[@name="per_page"]]/input[@name="assigned"]/@value)'));
        $this->assertSame('active', $xpath->evaluate('string(//form[.//select[@name="per_page"]]/input[@name="status"]/@value)'));
        $links = $xpath->query('//a[contains(@href, "page=2") or contains(@href, "sort=title")]');
        $this->assertGreaterThan(0, $links->length);
        foreach ($links as $link) {
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $filters);
            $this->assertSame('unassigned', $filters['assigned']);
            $this->assertSame('active', $filters['status']);
        }
        [, , $html] = $this->render($query + ['page' => '2']);
        $this->assertStringContainsString('6-6 de 6 ticket(s)', $html);
        [, , $html] = $this->render(array_replace($query, ['per_page' => 'all']));
        $this->assertStringContainsString('1-6 de 6 ticket(s)', $html);
    }

    /** @dataProvider restrictedRoles */
    public function testActiveFilterPreservesVisibilityAndBellRemainsAdminOnly(string $role): void
    {
        $container = $this->getAppInstance()->getContainer();
        $tickets = $container->get(DeskhelperTicketRepository::class);
        $users = $container->get(DeskhelperUserRepository::class);
        $viewer = $this->user($users, 'viewer@example.test');
        $users->approveUser($viewer, 1, [$role]);
        $own = $this->ticket($tickets, 'open', 'medium', 0, $viewer);
        $assigned = $this->ticket($tickets, 'in_progress', 'high', $viewer);
        $this->ticket($tickets, 'open');
        $this->ticket($tickets, 'closed', 'high', $viewer, $viewer);
        $found = $tickets->getTicketsForUser($viewer, [$role], ['status' => 'active']);
        $this->assertEqualsCanonicalizing($role === 'operator' ? [$own, $assigned] : [$own], array_column($found, 'id'));
        $_SESSION = ['deskhelper_user_id' => $viewer];
        [, $xpath] = $this->render(['view' => 'list', 'status' => 'active']);
        $this->assertSame(0, $xpath->query('//details[@class="db-notification-menu"]')->length);
        $this->assertSame('active', $xpath->evaluate('string(//select[@name="status"]/option[@selected]/@value)'));
    }

    public static function restrictedRoles(): array
    {
        return [['user'], ['operator']];
    }
}
