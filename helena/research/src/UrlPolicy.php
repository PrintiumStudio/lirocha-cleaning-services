<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class UrlPolicy{
 public static function fixture(string $url):string{
  // No redirects, DNS resolution, URL decoding or HTTP implementation. Exact byte equality, not suffix matching.
  if(!in_array($url,['https://manual.example.invalid/cleaning','https://safety.example.invalid/cleaning'],true))throw new Denied('research_url');
  return $url;
 }
}
