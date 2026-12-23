<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Images des PDF TCPDF, résolues via AssetMapper.
 *
 * TCPDF ne sait pas charger un chemin absolu en contexte web (il le préfixe
 * par DOCUMENT_ROOT) ni une URL /assets/… non compilée en dev : l'image est
 * donc intégrée directement dans le HTML (data URI base64).
 *
 *   <img src="{{ pdf_image('img/logo.png') }}" width="108">
 */
final class PdfExtension extends AbstractExtension
{
    public function __construct(
        private readonly AssetMapperInterface $assetMapper,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('pdf_image', $this->pdfImage(...)),
        ];
    }

    /**
     * @param string $logicalPath chemin logique AssetMapper (ex. « img/logo.png »)
     */
    public function pdfImage(string $logicalPath): string
    {
        $asset = $this->assetMapper->getAsset($logicalPath);

        if ($asset === null) {
            throw new \InvalidArgumentException(sprintf('Image PDF introuvable dans AssetMapper : "%s".', $logicalPath));
        }

        $content = $asset->content ?? file_get_contents($asset->sourcePath);

        if ($content === false) {
            throw new \RuntimeException(sprintf('Image PDF illisible : "%s".', $asset->sourcePath));
        }

        $type = (new \finfo(\FILEINFO_MIME_TYPE))->buffer($content) ?: 'image/png';
        $extension = substr($type, strlen('image/'));

        return sprintf('data:image/%s;base64,%s', $extension, base64_encode($content));
    }
}
