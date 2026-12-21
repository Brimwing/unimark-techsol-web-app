<?php
declare(strict_types=1);

final class Matcher {
    public function find(PDO $db, array $analysis, string $country, string $industry, string $icp, int $limit): array {
        $stmt = $db->query("SELECT id,company_name,website_url,website_domain,country_code,region,industry,employee_range,description,keywords,business_email,business_phone,linkedin_url,source_url,verification_status,contact_scope FROM prospect_companies WHERE is_active=1 AND do_not_contact=0 ORDER BY updated_at DESC LIMIT 5000");
        $rows = $stmt->fetchAll();
        $profileText = strtolower(trim($icp . ' ' . implode(' ', $analysis['keywords'] ?? [])));
        $profileWords = $this->tokens($profileText);
        $results = [];

        foreach ($rows as $row) {
            $score = 0;
            $reasons = [];
            $candidateCountry = strtoupper((string)$row['country_code']);
            if ($country === 'ALL') {
                $score += 8;
            } elseif ($candidateCountry === $country) {
                $score += 25;
                $reasons[] = 'Country match';
            } else {
                continue;
            }

            $candidateIndustry = strtolower((string)$row['industry']);
            if ($industry !== 'Any industry') {
                if ($candidateIndustry === strtolower($industry)) {
                    $score += 40;
                    $reasons[] = 'Industry match';
                } elseif (str_contains($candidateIndustry, strtolower($industry)) || str_contains(strtolower($industry), $candidateIndustry)) {
                    $score += 25;
                    $reasons[] = 'Related industry';
                }
            } else {
                foreach (($analysis['industries'] ?? []) as $detected) {
                    if (str_contains($candidateIndustry, strtolower($detected)) || str_contains(strtolower($detected), $candidateIndustry)) {
                        $score += 25;
                        $reasons[] = 'Related to your website profile';
                        break;
                    }
                }
            }

            $candidateText = strtolower(
                (string)$row['company_name'] . ' ' . (string)$row['industry'] . ' ' .
                (string)$row['description'] . ' ' . (string)$row['keywords']
            );
            $candidateWords = array_unique($this->tokens($candidateText));
            $overlap = array_intersect($profileWords, $candidateWords);
            $keywordScore = min(35, count($overlap) * 7);
            if ($keywordScore > 0) {
                $score += $keywordScore;
                $reasons[] = count($overlap) . ' profile keyword match' . (count($overlap) === 1 ? '' : 'es');
            }
            $score = min(100, $score);
            if ($score < 25) continue;

            $row['match_score'] = $score;
            $row['match_reason'] = $reasons ? implode(' · ', $reasons) : 'Country and business-profile similarity';
            $results[] = $row;
        }

        usort($results, static fn(array $a, array $b): int => $b['match_score'] <=> $a['match_score']);
        return array_slice($results, 0, max(1, min(10, $limit)));
    }

    private function tokens(string $text): array {
        preg_match_all('/[a-z][a-z0-9+#.-]{2,}/i', $text, $matches);
        $stop = array_flip(['the','and','for','with','from','that','this','have','your','our','their','they','them','into','more','than','when','where','what','which','who','how','can','are','was','were','has','had','not','but','all','any','www','http','https','com','business','company','companies','service','services','solution','solutions','technology']);
        $words = [];
        foreach ($matches[0] as $word) {
            $word = strtolower($word);
            if (strlen($word) >= 4 && !isset($stop[$word])) $words[] = $word;
        }
        return array_values(array_unique($words));
    }
}
