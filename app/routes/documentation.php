<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Application\Middleware\DeskhelperAuthMiddleware;
use App\Application\Middleware\DeskhelperRoleMiddleware;
use App\Application\Documentation\DocumentationCatalog;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use Slim\Exception\HttpNotFoundException;
use Slim\Views\Twig;

$documentationHome = function (Request $request, Response $response) use ($app): Response {
    $topic = $app->getContainer()->get(DocumentationCatalog::class)->homeTopic((array) ($_SESSION['deskhelper_user_roles'] ?? []));
    return $response->withHeader('Location', app_url($topic === null ? 'app' : 'documentacao/' . $topic))->withStatus(302);
};

$app->get('/documentacao', $documentationHome)->add(new DeskhelperAuthMiddleware());
$app->get('/guide', $documentationHome)->add(new DeskhelperAuthMiddleware());
$app->get('/admin/documentacao', $documentationHome)
    ->add(new DeskhelperRoleMiddleware(['admin']))->add(new DeskhelperAuthMiddleware());

$app->get('/admin/documentacao/{topic}', function (Request $request, Response $response, array $args) use ($app) {
    if ($app->getContainer()->get(DocumentationCatalog::class)->find((string) $args['topic']) === null) {
        throw new HttpNotFoundException($request);
    }

    return $response->withHeader('Location', app_url('documentacao/' . $args['topic']))->withStatus(302);
})->add(new DeskhelperRoleMiddleware(['admin']))->add(new DeskhelperAuthMiddleware());

$app->get('/help', function (Request $request, Response $response) use ($app): Response {
    $topic = $app->getContainer()->get(DocumentationCatalog::class)->homeTopic((array) ($_SESSION['deskhelper_user_roles'] ?? []), true);
    return $response->withHeader('Location', app_url($topic === null ? 'app' : 'documentacao/' . $topic))->withStatus(302);
})->add(new DeskhelperAuthMiddleware());

$app->get('/documentacao/{topic}', function (Request $request, Response $response, array $args) use ($app, $ensureCsrfToken) {
    /** @var DocumentationCatalog $catalog */
    $catalog = $app->getContainer()->get(DocumentationCatalog::class);
    $topic = (string) $args['topic'];
    $page = $catalog->find($topic);
    if ($page === null) {
        throw new HttpNotFoundException($request);
    }
    if (!isset($catalog->forRoles((array) ($_SESSION['deskhelper_user_roles'] ?? []))[$topic])) {
        return $response->withHeader('Location', app_url('app'))->withStatus(302);
    }

    // Only catalogued, versioned Markdown files are served; never read the installation's .env.
    $source = dirname(__DIR__, 2) . '/docs/' . $page['source'];
    if (!is_file($source)) {
        throw new HttpNotFoundException($request);
    }
    $environment = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false]);
    $environment->addExtension(new CommonMarkCoreExtension());
    $environment->addExtension(new TableExtension());
    $html = (new MarkdownConverter($environment))->convert((string) file_get_contents($source))->getContent();
    $summary = [];
    $html = preg_replace_callback('/<h2>(.*?)<\/h2>/s', static function (array $matches) use (&$summary): string {
        $id = 'secao-' . (count($summary) + 1);
        $summary[] = [
            'id' => $id,
            'title' => html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ];
        return '<h2 id="' . $id . '" tabindex="-1">' . $matches[1] . '</h2>';
    }, $html) ?? $html;

    return $app->getContainer()->get(Twig::class)->render($response, 'deskhelper-documentation.twig', [
        'documentationPage' => $topic,
        'documentationHtml' => $html,
        'documentationSummary' => $summary,
        'pageTitle' => $page['title'],
        'shellTitle' => $page['title'],
        'shellSubtitle' => $page['subtitle'],
        'shellBreadcrumbs' => [
            ['label' => 'Deskhelper', 'url' => app_url('app')],
            ['label' => 'Documentação', 'url' => app_url('documentacao')],
            ['label' => $page['title']],
        ],
        'csrfToken' => $ensureCsrfToken(),
    ]);
})->add(new DeskhelperAuthMiddleware());
