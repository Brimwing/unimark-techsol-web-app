<?php
declare(strict_types=1);

final class SiteAnalyzer {
    private const MAX_BYTES = 1258291;

    public function analyze(string $inputUrl): array {
        $url = trim($inputUrl);
        if ($url === '') throw new RuntimeException('Enter your company website.');
        if (!preg_match('~^https?://~i', $url)) $url = 'https://' . $url;

        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) throw new RuntimeException('Enter a valid public website address.');
        if (!empty($parts['user']) || !empty($parts['pass'])) throw new RuntimeException('Website URLs must not contain usernames or passwords.');
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme !== 'https') throw new RuntimeException('For security, website analysis currently requires HTTPS.');
        if (isset($parts['port']) && (int)$parts['port'] !== 443) throw new RuntimeException('Only standard HTTPS websites on port 443 can be analysed.');

        $host = strtolower(rtrim((string)$parts['host'], '.'));
        if (function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii !== false) $host = strtolower($ascii);
        }
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) || !preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $host)) {
            throw new RuntimeException('Enter a valid public domain name, not a local or private network address.');
        }
        foreach (['localhost', '.local', '.internal', '.test', '.invalid'] as $blocked) {
            if ($host === $blocked || str_ends_with($host, $blocked)) throw new RuntimeException('Local and private network addresses cannot be analysed.');
        }

        $ips = gethostbynamel($host);
        if (!$ips || count($ips) === 0) throw new RuntimeException('This domain did not resolve to a public IPv4 address. Please check the URL and try again.');
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('The website resolved to a restricted network address and was blocked for security.');
            }
        }

        $path = (string)($parts['path'] ?? '/');
        if ($path === '') $path = '/';
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $safeUrl = 'https://' . $host . $path . $query;

        $body = '';
        $contentType = '';
        $tooLarge = false;
        $ch = curl_init($safeUrl);
        if (!$ch) throw new RuntimeException('Website connection could not be started.');
        $resolve = $host . ':443:' . $ips[0];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RESOLVE => [$resolve],
            CURLOPT_USERAGENT => 'UnimarkLeadFinder/1.0 (+public homepage analysis)',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml;q=0.9'],
            CURLOPT_WRITEFUNCTION => static function($curl, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($tooLarge) throw new RuntimeException('The homepage is larger than the safe analysis limit (1.2 MB).');
        if ($ok === false || $status < 200 || $status >= 300) {
            if (in_array($status, [301,302,303,307,308], true)) {
                throw new RuntimeException('This website redirects to another address. Please enter its final HTTPS URL.');
            }
            throw new RuntimeException('The website could not be read safely. Check that its homepage is public and available over HTTPS.' . ($curlError ? '' : ''));
        }
        if (!str_contains($contentType, 'text/html') && !str_contains($contentType, 'application/xhtml+xml')) {
            throw new RuntimeException('The submitted address did not return a public HTML webpage.');
        }
        return $this->extract($safeUrl, $body);
    }

    private function extract(string $url, string $html): array {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        if (!$loaded) throw new RuntimeException('The website page could not be parsed.');

        $xpath = new DOMXPath($dom);
        $title = $this->nodeText($xpath->query('//title')->item(0));
        $description = '';
        foreach ($xpath->query('//meta[@name="description" or @property="og:description"]') as $meta) {
            $candidate = trim((string)$meta->getAttribute('content'));
            if ($candidate !== '') { $description = $candidate; break; }
        }
        $headings = [];
        foreach ($xpath->query('//h1 | //h2 | //h3') as $node) {
            $t = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
            if ($t !== '') $headings[] = $t;
        }
        foreach ($xpath->query('//script | //style | //noscript | //svg | //nav | //footer | //header') as $node) {
            $node->parentNode?->removeChild($node);
        }
        $bodyText = trim(preg_replace('/\s+/u', ' ', $dom->textContent) ?? '');
        $combined = trim($title . ' ' . $description . ' ' . implode(' ', $headings) . ' ' . substr($bodyText, 0, 7000));
        if (strlen($combined) < 40) throw new RuntimeException('There was not enough readable text on the homepage to understand the business.');

        $sectorMap = [
            'SaaS & Software' => ['saas','software','crm','erp','platform','cloud software','business software','subscription','application','api'],
            'IT & Technology Services' => ['it services','managed services','cybersecurity','cloud migration','network security','it consulting','infrastructure','software development','technology consulting'],
            'Manufacturing' => ['manufacturing','factory','industrial','production','machinery','components','fabrication','assembly'],
            'Financial Services & FinTech' => ['fintech','banking','payments','payment gateway','lending','insurance','wealth management','financial services'],
            'Healthcare & HealthTech' => ['healthcare','hospital','clinic','medical','healthtech','pharma','pharmaceutical','diagnostic'],
            'Retail & E-commerce' => ['ecommerce','e-commerce','retail','online store','marketplace','consumer products'],
            'Logistics & Supply Chain' => ['logistics','supply chain','freight','shipping','warehouse','transportation','fleet'],
            'Education & EdTech' => ['education','edtech','learning platform','school','university','training'],
            'Professional & Marketing Services' => ['marketing agency','digital marketing','consulting','professional services','advertising','brand strategy'],
            'Construction & Real Estate' => ['construction','real estate','property','proptech','architecture','engineering'],
            'Energy & CleanTech' => ['renewable energy','solar','energy','cleantech','sustainability','electric vehicle']
        ];
        $lower = strtolower($combined);
        $scores = [];
        foreach ($sectorMap as $sector => $terms) {
            $score = 0;
            foreach ($terms as $term) {
                if (str_contains($lower, $term)) $score++;
            }
            if ($score > 0) $scores[$sector] = $score;
        }
        arsort($scores);
        $keywords = $this->keywords($combined);
        $topIndustries = array_slice(array_keys($scores), 0, 4);

        return [
            'url' => $url,
            'domain' => lf_domain($url),
            'title' => $title !== '' ? $title : lf_domain($url),
            'description' => $description !== '' ? $description : 'Public homepage content was analysed for products, services and market terminology.',
            'industries' => $topIndustries,
            'business_type' => $topIndustries[0] ?? 'General B2B',
            'keywords' => $keywords,
            'analysis_text' => substr($combined, 0, 8000),
        ];
    }

    private function keywords(string $text): array {
        $stop = array_flip(['about','your','with','from','that','this','have','will','their','they','them','into','more','than','when','where','what','which','who','how','can','our','you','for','the','and','are','was','were','has','had','not','but','all','any','its','our','www','http','https','com','india','business','company','services','service','solutions','solution','home','page']);
        preg_match_all('/[a-z][a-z0-9+#.-]{2,}/i', strtolower($text), $matches);
        $counts = [];
        foreach ($matches[0] as $word) {
            if (isset($stop[$word]) || strlen($word) < 4 || is_numeric($word)) continue;
            $counts[$word] = ($counts[$word] ?? 0) + 1;
        }
        arsort($counts);
        return array_slice(array_keys($counts), 0, 18);
    }

    private function nodeText(?DOMNode $node): string {
        return $node ? trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '') : '';
    }
}
