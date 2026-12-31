<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\AccountAction;
use App\Exception\AccountRuleException;
use App\Form\UserType;
use App\Repository\UserRepository;
use App\Service\AccountManager;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/user')]
#[IsGranted('ROLE_ADMIN')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly AccountManager $accountManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    #[Route(name: 'app_user_index', methods: ['GET'])]
    public function index(Request $request, UserRepository $userRepository, PaginatorInterface $paginator): Response
    {
        $search = $request->query->get('search');
        $role = $request->query->get('role');
        $status = $request->query->get('isActive');

        $isActive = match ($status) {
            'Y' => true,
            'N' => false,
            default => null,
        };

        $users = $paginator->paginate(
            $userRepository->findBySearchQuery($search, $role, $isActive),
            $request->query->getInt('page', 1),
            10
        );

        return $this->render('user/index.html.twig', [
            'users' => $users,
            'search' => $search,
            'role' => $role,
            'status' => $status,
        ]);
    }

    #[Route('/new', name: 'app_user_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $currentUser): Response
    {
        $user = new User();
        $form = $this->createForm(UserType::class, $user, ['is_new' => true]);

        if ($this->handle($form, $request, $user, $currentUser)) {
            $this->addFlash('success', 'Le compte est créé.');

            return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/new.html.twig', ['user' => $user, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_user_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(User $user): Response
    {
        return $this->render('user/show.html.twig', ['user' => $user]);
    }

    #[Route('/{id}/edit', name: 'app_user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, User $user, #[CurrentUser] User $currentUser): Response
    {
        $form = $this->createForm(UserType::class, $user, ['is_own_account' => $user->getId() === $currentUser->getId()]);

        if ($this->handle($form, $request, $user, $currentUser)) {
            $this->addFlash('success', 'Le compte est modifié.');

            return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/edit.html.twig', ['user' => $user, 'form' => $form]);
    }

    #[Route('/{id}/{action}', name: 'app_user_state', requirements: ['id' => '\d+', 'action' => 'disable|enable|lock|unlock'], methods: ['POST'])]
    public function changeState(Request $request, User $user, AccountAction $action, #[CurrentUser] User $currentUser): Response
    {
        if (!$this->isCsrfTokenValid('account-state-'.$user->getId(), $request->request->getString('_token'))) {
            $this->addFlash('danger', 'La page a expiré. Rien n\'a changé : réessayez.');
        } else {
            try {
                $action->applyTo($user);
                $this->accountManager->save($user, $currentUser);
                $this->addFlash('success', $action->done());
            } catch (AccountRuleException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->redirectToRoute('app_user_show', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<User> $form
     *
     * @return bool vrai si le compte est enregistré
     */
    private function handle(FormInterface $form, Request $request, User $user, User $currentUser): bool
    {
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return false;
        }

        $plainPassword = $form->get('plainPassword')->getData();
        if ($plainPassword) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        }

        try {
            $this->accountManager->save($user, $currentUser);
        } catch (AccountRuleException $exception) {
            $form->addError(new FormError($exception->getMessage()));

            return false;
        }

        return true;
    }
}
