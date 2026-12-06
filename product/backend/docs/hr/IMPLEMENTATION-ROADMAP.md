# Aprilo HR v3.0 — Phased Implementation Roadmap

Execution strictly follows an **incremental, verified vertical-slice strategy** rather than generating unverified breadth.

## Phase 1 (Active — Vertical Slice 1): Requirement-Driven Autonomous Recruitment
**Flagship Customer Journey:**
> *"I need four Java developers with 4–7 years of experience in Hyderabad, with Spring Boot and Microservices."*

**Deliverables:**
1. Additive migration `2026_12_06_000007_create_hr_v3_requirement_sourcing_tables.php` (`hr_hiring_requirements`, `hr_requirement_skills`, `hr_source_connections`, `hr_sourcing_runs`, `hr_sourcing_results`, `hr_agent_executions`).
2. `RequirementAnalystService`: Natural-language requirement extraction, clarifying question generation, mandatory/preferred skills + synonym expansion, AI gateway support with transparent deterministic fallback, and `hr_agent_executions` observability.
3. Provider-independent `RecruitmentConnectorInterface`:
   - `InternalCandidatePoolConnector` (queries real tenant `hr_candidates`)
   - `DemoTalentConnector` (explicitly labelled `is_demo = true`, deterministic Hyderabad Java developer dataset including intentional duplicates to verify deduplication)
   - Honest `not_configured` status for external portals (LinkedIn Recruiter, Naukri RMS, Indeed) until real OAuth/API credentials are supplied.
4. `RequirementWorkflowService`: Enforces separate Requirement vs. Candidate state machines, mandatory HR Approval gate before sourcing, multi-source normalization & deduplication, explainable weighted matching (missing fields disclosed neutrally, never penalized as negative facts), persistent HR selection, and unified Live Workflow Activity Timeline.
5. Versioned `/api/v1/hr/requirements/*` and `/api/v1/hr/sources/*` REST APIs with tenant isolation and RBAC.
6. Isolated fictional demo tenant seeder (`NovaTechDemoTenantSeeder` — **NovaTech Solutions Pvt. Ltd., Hyderabad**, 48 fictional employees, 5 departments, 5 jobs, guided 4-Java-developer requirement).
7. End-to-end UI in the HR Console (`/admin/hr`) with zero dead buttons, zero fabricated metrics in non-demo tenants, and complete loading/empty/error/permission states.
8. Automated verification (`HrV3VerticalSliceOneTest.php`) + full regression suite (`./scripts/quality-check.ps1`).

## Phase 2: Candidate Engagement & Outreach Policies
- Queued async resume parsing (`ParseCandidateResumeJob`) using `DocumentParser`.
- Outreach policy engine: Mode A (manual approval per message), Mode B (template-approved auto-send), Mode C (scheduled follow-ups).
- Email & WhatsApp (`WhatsAppCloudApi`) candidate outreach with response logging and opt-out enforcement.

## Phase 3: Recruitment Completion & Visual Document Studio
- Connect Vertical Slice 1 selected candidates directly into existing `HrApplication` -> `InterviewService` -> `OfferService` -> `OnboardingVerificationService` pipeline.
- Visual Document Studio (Offer Letter, Appointment Letter, Experience Letter, ID Card template editor + server-side PDF export).

## Phase 4: Visual Workflow Studio & AI Agent Control Center
- Interactive node-based Workflow Studio UI backed by `HrWorkflowDefinition` / `HrWorkflowExecution`.
- AI Agent Control Center with policy guardrails, execution traces, and per-tenant token budgets.

## Phase 5: Dedicated Next.js HR Product Portals
- Standalone Next.js portals for HR Admin, Consultancy Workspace, Employee Self-Service, and Client Hiring Manager consuming `/api/v1/hr/*`.
