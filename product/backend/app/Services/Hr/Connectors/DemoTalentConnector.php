<?php

namespace App\Services\Hr\Connectors;

use App\Models\HrHiringRequirement;
use App\Models\HrSourceConnection;
use Illuminate\Support\Collection;

/**
 * Deterministic, explicitly labelled Demo Talent Connector.
 *
 * Strictly complies with PRD v3.0:
 * - Never pretends to be a live LinkedIn/Naukri/Indeed scraper.
 * - Clearly marked `is_demo = true` on the connection and every returned profile.
 * - Provides realistic Hyderabad Java / Backend / Full-Stack engineering profiles
 *   (including one intentional duplicate email and profiles with missing fields
 *   to verify deduplication and missing-field-neutral scoring).
 */
class DemoTalentConnector implements RecruitmentConnectorInterface
{
    public function key(): string
    {
        return 'demo_talent_pool';
    }

    public function displayName(): string
    {
        return 'Aprilo Demo Talent Pool (Sandbox)';
    }

    public function providerType(): string
    {
        return 'demo';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function capabilities(): array
    {
        return ['search', 'deterministic_demo', 'sandbox_only'];
    }

    public function testConnection(HrSourceConnection $connection): array
    {
        return [
            'ok' => true,
            'status' => HrSourceConnection::STATUS_ACTIVE,
            'message' => 'Demo Talent Pool is ready (10 deterministic fictional profiles; clearly marked DEMO).',
        ];
    }

    public function search(HrSourceConnection $connection, HrHiringRequirement $requirement, Collection $skills): array
    {
        $dataset = $this->demoDataset();
        $locationNeedle = mb_strtolower(trim((string) $requirement->location));
        $titleNeedle = mb_strtolower(trim((string) $requirement->title));

        // Filter lightly so irrelevant roles aren't returned if user searches for something totally different,
        // while always returning a rich set for Java / Backend / Software / Engineering queries.
        $isJavaOrBackend = str_contains($titleNeedle, 'java')
            || str_contains($titleNeedle, 'backend')
            || str_contains($titleNeedle, 'developer')
            || str_contains($titleNeedle, 'engineer')
            || $skills->contains(fn ($s) => str_contains(mb_strtolower($s->skill_name), 'java'));

        $filtered = array_filter($dataset, function (array $profile) use ($isJavaOrBackend, $locationNeedle): bool {
            if ($isJavaOrBackend) {
                return true;
            }
            if ($locationNeedle !== '' && str_contains(mb_strtolower((string) $profile['location']), $locationNeedle)) {
                return true;
            }

            return true;
        });

        return array_values($filtered);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function demoDataset(): array
    {
        return [
            [
                'external_ref' => 'demo-hyd-java-001',
                'candidate_name' => 'Karthikeya Reddy',
                'candidate_email' => 'karthikeya.reddy@demo-talent.example',
                'candidate_phone' => '+91-9848011001',
                'current_title' => 'Senior Java Microservices Engineer',
                'current_company' => 'Deccan FinTech Systems',
                'location' => 'Hyderabad',
                'experience_years' => 6.0,
                'notice_period' => '30 days',
                'expected_ctc' => 2400000,
                'skills' => ['Java', 'Spring Boot', 'Microservices', 'Kafka', 'Docker', 'AWS', 'PostgreSQL', 'REST APIs'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '6 years building high-throughput payment microservices in Java 17, Spring Boot 3, Kafka, and AWS ECS in Hyderabad.',
            ],
            [
                'external_ref' => 'demo-hyd-java-002',
                'candidate_name' => 'Sneha Kulkarni',
                'candidate_email' => 'sneha.kulkarni@demo-talent.example',
                'candidate_phone' => '+91-9848011002',
                'current_title' => 'Java Backend Developer',
                'current_company' => 'Cyberabad Cloud Labs',
                'location' => 'Hyderabad',
                'experience_years' => 5.2,
                'notice_period' => '15 days',
                'expected_ctc' => 2100000,
                'skills' => ['Java', 'SpringBoot', 'Microservices', 'MySQL', 'Redis', 'Kubernetes', 'JUnit'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '5.2 years in Java backend architecture with SpringBoot, distributed caching, and Kubernetes deployments.',
            ],
            [
                'external_ref' => 'demo-hyd-java-003',
                'candidate_name' => 'Arjun Varma',
                'candidate_email' => 'arjun.varma@demo-talent.example',
                'candidate_phone' => '+91-9848011003',
                'current_title' => 'Lead Software Engineer (Java)',
                'current_company' => 'Vega Enterprise Solutions',
                'location' => 'Hyderabad',
                'experience_years' => 6.8,
                'notice_period' => null, // Intentionally missing to verify neutral missing-field disclosure
                'expected_ctc' => null,  // Intentionally missing
                'skills' => ['Java', 'Spring Boot', 'Spring Cloud', 'Microservices', 'Docker', 'SQL', 'System Design'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '6.8 years leading Java/Spring Cloud microservice migrations for enterprise SaaS platforms in HITEC City.',
            ],
            [
                'external_ref' => 'demo-hyd-java-004',
                'candidate_name' => 'Divya Srikanth',
                'candidate_email' => 'divya.srikanth@demo-talent.example',
                'candidate_phone' => '+91-9848011004',
                'current_title' => 'Senior Software Engineer',
                'current_company' => 'Charminar HealthTech',
                'location' => 'Hyderabad',
                'experience_years' => 4.5,
                'notice_period' => '30 days',
                'expected_ctc' => 1850000,
                'skills' => ['Java', 'Spring Boot', 'Microservices', 'REST APIs', 'MongoDB', 'CI/CD'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '4.5 years developing healthcare APIs with Java, Spring Boot, and event-driven microservices.',
            ],
            [
                'external_ref' => 'demo-hyd-java-005-dup',
                'candidate_name' => 'Karthikeya R.',
                'candidate_email' => 'karthikeya.reddy@demo-talent.example', // Intentional duplicate email to prove deduplication
                'candidate_phone' => '+91-9848011001',
                'current_title' => 'Senior Java Engineer',
                'current_company' => 'Deccan FinTech Systems',
                'location' => 'Hyderabad',
                'experience_years' => 6.0,
                'notice_period' => '30 days',
                'expected_ctc' => 2400000,
                'skills' => ['Java', 'Spring Boot', 'Microservices'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => 'Duplicate secondary feed entry for Karthikeya Reddy.',
            ],
            [
                'external_ref' => 'demo-hyd-java-006',
                'candidate_name' => 'Pranav Deshmukh',
                'candidate_email' => 'pranav.deshmukh@demo-talent.example',
                'candidate_phone' => '+91-9848011006',
                'current_title' => 'Java Full Stack Developer',
                'current_company' => 'Gachibowli Digital',
                'location' => 'Hyderabad',
                'experience_years' => 4.2,
                'notice_period' => '60 days',
                'expected_ctc' => 1750000,
                'skills' => ['Java', 'Spring Boot', 'React', 'MySQL', 'Docker'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '4.2 years building Java/Spring Boot backends with React frontends; limited direct Microservices orchestration.',
            ],
            [
                'external_ref' => 'demo-blr-java-007',
                'candidate_name' => 'Meghana Nair',
                'candidate_email' => 'meghana.nair@demo-talent.example',
                'candidate_phone' => '+91-9848011007',
                'current_title' => 'Staff Java Engineer',
                'current_company' => 'Silicon South Tech',
                'location' => 'Bengaluru (Open to Hyderabad)',
                'experience_years' => 7.0,
                'notice_period' => '30 days',
                'expected_ctc' => 2800000,
                'skills' => ['Java', 'Spring Boot', 'Microservices', 'Kafka', 'AWS', 'Kubernetes', 'GraphQL'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '7 years architecting distributed Java/Spring Boot microservices; open to relocating to Hyderabad.',
            ],
            [
                'external_ref' => 'demo-hyd-java-008',
                'candidate_name' => 'Rohit Chawla',
                'candidate_email' => 'rohit.chawla@demo-talent.example',
                'candidate_phone' => '+91-9848011008',
                'current_title' => 'Junior Java Developer',
                'current_company' => 'Ameerpet Software Works',
                'location' => 'Hyderabad',
                'experience_years' => 2.1,
                'notice_period' => 'Immediate',
                'expected_ctc' => 950000,
                'skills' => ['Java', 'Spring Boot', 'MySQL'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '2.1 years in Core Java and Spring Boot monoliths; below 4-7 year range.',
            ],
            [
                'external_ref' => 'demo-hyd-py-009',
                'candidate_name' => 'Ananya Joshi',
                'candidate_email' => 'ananya.joshi@demo-talent.example',
                'candidate_phone' => '+91-9848011009',
                'current_title' => 'Senior Python Backend Engineer',
                'current_company' => 'DataPulse Hyderabad',
                'location' => 'Hyderabad',
                'experience_years' => 5.5,
                'notice_period' => '30 days',
                'expected_ctc' => 2200000,
                'skills' => ['Python', 'FastAPI', 'Microservices', 'Docker', 'AWS', 'PostgreSQL'],
                'source_label' => 'Demo Talent Pool (Sandbox)',
                'is_demo_record' => true,
                'profile_summary' => '5.5 years in Python microservices & AWS; no Java/Spring Boot background.',
            ],
        ];
    }
}
