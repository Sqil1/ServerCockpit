<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\ORM\QueryBuilder;
use Knp\Component\Pager\Pagination\PaginationInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Découpe une liste en pages, quel que soit le numéro écrit dans l'adresse.
 */
final class ListPaginator
{
    // Au-delà, le calcul du rang de départ dépasserait la taille d'un nombre entier.
    private const MAX_PAGE = 1_000_000;

    public function __construct(private readonly PaginatorInterface $paginator)
    {
    }

    /**
     * @return PaginationInterface<int, mixed>
     */
    public function paginate(QueryBuilder $query, Request $request, int $limit): PaginationInterface
    {
        $page = max(1, min(self::MAX_PAGE, (int) $request->query->get('page', '1')));

        return $this->paginator->paginate($query, $page, $limit, [
            // Une page trop grande affiche la dernière.
            PaginatorInterface::PAGE_OUT_OF_RANGE => PaginatorInterface::PAGE_OUT_OF_RANGE_FIX,
        ]);
    }
}
