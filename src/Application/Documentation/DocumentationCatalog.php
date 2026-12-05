<?php

declare(strict_types=1);

namespace App\Application\Documentation;

final class DocumentationCatalog
{
    public function __construct(private array $pages)
    {
    }

    public function profile(array $roles): ?string
    {
        foreach (['admin', 'operator', 'user'] as $profile) {
            if (in_array($profile, $roles, true)) {
                return $profile;
            }
        }

        return null;
    }

    public function homeTopic(array $roles, bool $faq = false): ?string
    {
        $suffix = ['admin' => 'administrador', 'operator' => 'operador', 'user' => 'usuario'];
        $profile = $this->profile($roles);

        return $profile === null ? null : ($faq ? 'perguntas-' : 'guia-') . $suffix[$profile];
    }

    public function find(string $topic): ?array
    {
        return $this->pages[$topic] ?? null;
    }

    public function forRoles(array $roles): array
    {
        $profile = $this->profile($roles);
        if ($profile === null) {
            return [];
        }

        return array_filter($this->pages, static fn (array $page): bool => in_array($profile, $page['roles'], true));
    }

    public function menu(array $roles): array
    {
        $pages = $this->forRoles($roles);
        $home = $this->homeTopic($roles);
        if ($home !== null && isset($pages[$home])) {
            $pages = [$home => $pages[$home]] + $pages;
        }

        $groups = ['Orientações' => [], 'Administração' => [], 'Guias para suporte' => [], 'Documentação técnica' => []];
        foreach ($pages as $topic => $page) {
            $group = $page['group'];
            $forUser = in_array('user', $page['roles'], true);
            $forOperator = in_array('operator', $page['roles'], true);
            if ($this->profile($roles) === 'admin' && $forUser !== $forOperator) {
                $group = 'Guias para suporte';
            }
            $groups[$group][$topic] = $page;
        }

        return array_filter($groups);
    }
}
