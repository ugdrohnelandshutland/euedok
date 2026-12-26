<?php
declare(strict_types=1);

namespace Euedok;

/** Meldung für Menschen; $element = betroffenes Formularelement (null = ganze Datei). Enthält nie ganze Eingaben. */
final class PdfFormException extends \RuntimeException
{
    public function __construct(string $message, public readonly ?int $element = null)
    {
        parent::__construct($message);
    }
}
