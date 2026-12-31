<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\MonitoringSnapshot;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/dashboard', name: 'dashboard_')]
#[IsGranted('ROLE_USER')]
final class DashboardController extends AbstractController
{
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(MonitoringSnapshot $snapshot): Response
    {
        return $this->render('dashboard/dashboard.html.twig', ['blocks' => $snapshot->take()]);
    }

    /**
     * Lue par le tableau de bord pour se mettre à jour.
     */
    #[Route('/api/system-stats', name: 'api_system_stats', methods: ['GET'])]
    public function getSystemStats(MonitoringSnapshot $snapshot): JsonResponse
    {
        return $this->json(['blocks' => $snapshot->take()]);
    }

    /**
     * Contrôle de santé, pour une surveillance extérieure.
     */
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function healthCheck(): JsonResponse
    {
        return $this->json([
            'status' => 'ok',
            'timestamp' => time(),
            'server' => gethostname(),
            'php_version' => \PHP_VERSION,
        ]);
    }
}
