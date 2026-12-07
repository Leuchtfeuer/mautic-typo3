<?php

declare(strict_types=1);

/*
 * This file is part of the "Mautic" extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * (c) Leuchtfeuer Digital Marketing <dev@leuchtfeuer.com>
 */

namespace Leuchtfeuer\Mautic;

use Leuchtfeuer\Mautic\Hooks\MauticFormHook;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Form\Mvc\Persistence\FormPersistenceManager;

return static function (ContainerConfigurator $container, ContainerBuilder $containerBuilder): void {
    // EXT:form is optional; its services only exist when it is loaded.
    if (!$containerBuilder->hasDefinition(FormPersistenceManager::class)) {
        return;
    }

    $services = $container->services();
    $services->defaults()->autowire()->autoconfigure();
    $services->load('Leuchtfeuer\\Mautic\\Domain\\Finishers\\', '../Classes/Domain/Finishers/*');
    $services->load('Leuchtfeuer\\Mautic\\Domain\\Model\\FormElement\\', '../Classes/Domain/Model/FormElement/*');
    $services->set(MauticFormHook::class)->public();
};
