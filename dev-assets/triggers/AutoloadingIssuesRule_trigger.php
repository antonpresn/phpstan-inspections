<?php declare(strict_types=1);

// Trigger: The file is named "AutoloadingIssuesRule_trigger.php" but contains a class named "WrongClassName".
// The rule flags files with exactly 1 class whose name does not match the filename.

class WrongClassName
{
    public function test(): void
    {
    }
}
