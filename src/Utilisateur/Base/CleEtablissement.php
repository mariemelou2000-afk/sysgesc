<?php

declare(strict_types=1);

namespace App\Utilisateur\Base;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * Déclare la clé étrangère utilisateur.etablissement_id, qui n'est qu'un nombre dans l'entité :
 * sinon, la prochaine migration générée la supprimerait.
 */
#[AsDoctrineListener(ToolEvents::postGenerateSchema)]
final readonly class CleEtablissement
{
    public const string NOM = 'FK_1D1C63B3FF631228';

    public function postGenerateSchema(GenerateSchemaEventArgs $evenement): void
    {
        $schema = $evenement->getSchema();
        if ($schema->hasTable('etablissement') && $schema->hasTable('utilisateur')) {
            $schema->getTable('utilisateur')->addForeignKeyConstraint('etablissement', ['etablissement_id'], ['id'], [], self::NOM);
        }
    }
}
