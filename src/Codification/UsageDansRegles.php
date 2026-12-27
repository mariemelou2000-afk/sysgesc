<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\RegleCodeType;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Usage\SourceUsage;
use Doctrine\ORM\EntityManagerInterface;

/** Les règles de code du type citent les natures par leur code (signature_natures). */
final readonly class UsageDansRegles implements SourceUsage
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function compter(string $classe, array $elements): array
    {
        if (NatureTechnique::class !== $classe) {
            return [];
        }

        $nombres = [];
        foreach ($this->em->getRepository(RegleCodeType::class)->findAll() as $regle) {
            $codes = explode('+', $regle->getSignatureNatures());
            foreach ($elements as $element) {
                if (\in_array($element->getCode(), $codes, true)) {
                    $id = (int) $element->getId();
                    $nombres[$id] = ($nombres[$id] ?? 0) + 1;
                }
            }
        }

        return $nombres;
    }
}
