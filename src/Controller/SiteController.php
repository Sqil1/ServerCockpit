<?php

declare(strict_types=1);

namespace App\Controller;

use App\Data\SiteData;
use App\Entity\Site;
use App\Enum\SiteAction;
use App\Exception\SiteRuleException;
use App\Form\SiteType;
use App\Repository\SiteCheckRepository;
use App\Repository\SiteRepository;
use App\Site\Availability;
use App\Site\OutageFinder;
use App\Site\SiteManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class SiteController extends AbstractController
{
    private const DAY = 86400;
    private const MONTH = 30 * self::DAY;
    private const LATEST_CHECKS = 20;
    private const LATEST_OUTAGES = 10;

    public function __construct(
        private readonly SiteCheckRepository $checkRepository,
        private readonly SiteManager $siteManager,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/sites', name: 'app_site_index', methods: ['GET'])]
    public function index(SiteRepository $siteRepository): Response
    {
        $now = $this->now();

        return $this->render('site/index.html.twig', [
            'now' => $now,
            'sites' => $siteRepository->findByArchived(false),
            'archived' => $this->isGranted('ROLE_ADMIN') ? $siteRepository->findByArchived(true) : [],
            'day' => $this->checkRepository->availability($now, self::DAY),
            'month' => $this->checkRepository->availability($now, self::MONTH),
        ]);
    }

    #[Route('/sites/{id}', name: 'app_site_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Site $site, OutageFinder $outageFinder): Response
    {
        if ($site->isArchived() && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createNotFoundException();
        }

        $now = $this->now();
        $none = new Availability(0, 0, 0);

        return $this->render('site/show.html.twig', [
            'now' => $now,
            'site' => $site,
            'day' => $this->checkRepository->availability($now, self::DAY)[$site->getId()] ?? $none,
            'month' => $this->checkRepository->availability($now, self::MONTH)[$site->getId()] ?? $none,
            'outages' => \array_slice($outageFinder->find($this->checkRepository->history($site, $now - self::MONTH), $now), 0, self::LATEST_OUTAGES),
            'checks' => $this->checkRepository->latest($site, self::LATEST_CHECKS),
        ]);
    }

    #[Route('/admin/sites/new', name: 'app_site_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function new(Request $request): Response
    {
        $data = new SiteData();
        $form = $this->createForm(SiteType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $site = new Site($this->now());
            $data->applyTo($site, $this->now());
            try {
                $this->siteManager->add($site);
                $this->addFlash('success', 'Le site est ajouté. Il sera contrôlé au prochain passage.');

                return $this->redirectToRoute('app_site_show', ['id' => $site->getId()], Response::HTTP_SEE_OTHER);
            } catch (SiteRuleException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('site/form.html.twig', ['form' => $form, 'site' => null]);
    }

    #[Route('/admin/sites/{id}/edit', name: 'app_site_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, Site $site, EntityManagerInterface $entityManager): Response
    {
        $data = SiteData::fromSite($site);
        $form = $this->createForm(SiteType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data->applyTo($site, $this->now());
            $entityManager->flush();
            $this->addFlash('success', 'Le site est modifié.');

            return $this->redirectToRoute('app_site_show', ['id' => $site->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('site/form.html.twig', ['form' => $form, 'site' => $site]);
    }

    #[Route('/admin/sites/{id}/{action}', name: 'app_site_state', requirements: ['id' => '\d+', 'action' => 'pause|resume|archive|restore'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function changeState(Request $request, Site $site, SiteAction $action): Response
    {
        if (!$this->isCsrfTokenValid('site-state-'.$site->getId(), $request->request->getString('_token'))) {
            $this->addFlash('danger', 'La page a expiré. Rien n\'a changé : réessayez.');
        } else {
            try {
                $this->siteManager->apply($site, $action);
                $this->addFlash('success', $action->done());
            } catch (SiteRuleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->redirectToRoute('app_site_show', ['id' => $site->getId()], Response::HTTP_SEE_OTHER);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
