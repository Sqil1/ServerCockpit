<?php

declare(strict_types=1);

namespace App\Controller;

use App\ServerService\ServiceStatusReader;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Montre l'état des services. Lecture seule : aucune action n'existe ici.
 */
#[IsGranted('ROLE_USER')]
final class ServiceController extends AbstractController
{
    #[Route('/services', name: 'app_service_index', methods: ['GET'])]
    public function index(ServiceStatusReader $reader, ClockInterface $clock): Response
    {
        return $this->render('service/index.html.twig', [
            'report' => $reader->read(),
            'now' => $clock->now()->getTimestamp(),
        ]);
    }
}
