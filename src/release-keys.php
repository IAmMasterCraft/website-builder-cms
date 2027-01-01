<?php
declare(strict_types=1);

// Public halves of the keys that sign Gather's packages (bin/release-key makes
// a pair and prints the line to add). A package signed by none of them is
// refused (Addendum I5). Your own builds: 'updates' => ['keys' => [...]] in config.php.
return [
];
