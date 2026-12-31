<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use App\Security\PasswordPolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * @extends AbstractType<User>
 */
final class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $ownAccountHelp = $options['is_own_account'] ? 'Seul un autre administrateur peut changer ce réglage sur votre compte.' : null;

        $builder
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'empty_data' => '',
                'attr' => ['placeholder' => 'exemple@domaine.com'],
            ])
            ->add('username', TextType::class, [
                'label' => "Nom d'utilisateur",
                'empty_data' => '',
            ])
            ->add('firstName', TextType::class, [
                'label' => 'Prénom',
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
            ])
            ->add('roles', ChoiceType::class, [
                'label' => 'Rôles',
                'choices' => [
                    'Utilisateur' => 'ROLE_USER',
                    'Administrateur' => 'ROLE_ADMIN',
                ],
                'multiple' => true,
                'expanded' => true,
                // Un champ désactivé ignore aussi ce que le navigateur envoie.
                'disabled' => $options['is_own_account'],
                'help' => $ownAccountHelp,
            ])
            ->add('isActive', ChoiceType::class, [
                'label' => 'Compte actif',
                'choices' => [
                    'Actif' => true,
                    'Inactif' => false,
                ],
                'invalid_message' => 'Choisissez « Actif » ou « Inactif ».',
                'constraints' => [new NotNull(message: 'Choisissez « Actif » ou « Inactif ».')],
                // Sans réponse valable, le compte garde son état.
                'setter' => static function (User $user, ?bool $active): void {
                    if (null !== $active) {
                        $user->setIsActive($active);
                    }
                },
                'disabled' => $options['is_own_account'],
                'help' => $ownAccountHelp,
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'Mot de passe',
                'mapped' => false,
                'required' => $options['is_new'],
                'attr' => [
                    'placeholder' => $options['is_new'] ? 'Mot de passe' : 'Laisser vide pour ne pas changer',
                    'autocomplete' => 'new-password',
                ],
                'help' => \sprintf('%d caractères au moins.', PasswordPolicy::MIN_LENGTH),
                'constraints' => PasswordPolicy::constraints($options['is_new']),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'is_new' => false,
            'is_own_account' => false,
        ]);
        $resolver->setAllowedTypes('is_new', 'bool');
        $resolver->setAllowedTypes('is_own_account', 'bool');
    }
}
