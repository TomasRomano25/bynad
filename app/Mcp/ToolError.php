<?php

namespace App\Mcp;

/**
 * A problem the caller can fix (bad id, missing field, ambiguous name).
 * Reported back as a tool error, not as a crash.
 */
class ToolError extends \RuntimeException
{
}
