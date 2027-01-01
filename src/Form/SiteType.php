<?php

declare(strict_types=1);

namespace App\Form;

use App\Data\SiteData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<SiteData>
 */
final class SiteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'attr' => ['placeholder' => 'Mon blog'],
            ])
            ->add('url', TextType::class, [
                'label' => 'Adresse du site',
                'help' => 'En http ou https, sans mot de passe. Un service interne se suit par la page « Services et conteneurs ».',
                'attr' => ['placeholder' => 'https://www.exemple.fr/', 'inputmode' => 'url'],
            ])
            ->add('expectedStatus', IntegerType::class, [
                'label' => 'Code de réponse attendu',
                'help' => '200 pour une page normale.',
                'invalid_message' => 'Indiquez un code entre 200 et 599.',
            ])
            ->add('expectedText', TextType::class, [
                'label' => 'Texte attendu dans la page (facultatif)',
                'required' => false,
                'help' => 'Majuscules et minuscules comptent. Cherché dans les 512 premiers Ko de la page.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SiteData::class]);
    }

    public function getBlockPrefix(): string
    {
        return 'site';
    }
}
