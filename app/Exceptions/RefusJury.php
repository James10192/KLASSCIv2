<?php

namespace App\Exceptions;

/** Seuls les motifs métier destinés au jury peuvent être affichés. */
final class RefusJury extends \LogicException
{
}
