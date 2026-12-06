# APRILO HR
## Product Requirements Document (PRD) v2.0

**Product:** Aprilo HR  
**Company:** Aprilo Infotech  
**Category:** AI-powered HR Operations & Recruitment Automation SaaS  
**Version:** 2.0  
**Status:** Product Direction Approved — Ready for Technical Planning  
**Market:** Global-ready, India-first launch  
**Primary Customers:** SMEs, Startups, HR Consultancies, Recruitment Agencies  
**Architecture:** Multi-tenant SaaS, API-first, AI-assisted, event-driven

---

# 1. Product Vision

Aprilo HR is an AI-powered HR Operations and Consultancy Automation Platform designed to automate recruitment, employee administration, documentation, HR workflows, and employee support.

The platform should help businesses manage HR operations without requiring large HR teams and help HR consultancies manage multiple client organizations through one centralized system.

### Product mission

Make professional HR operations affordable, accessible and automated for businesses of every size.

### Core value proposition

- Reduce repetitive HR administrative work.
- Reduce recruitment turnaround time.
- Automate candidate screening and communication.
- Centralize employee and candidate information.
- Automate document collection and generation.
- Enable HR consultancies to manage multiple clients.
- Provide AI-powered HR assistance.
- Reduce dependence on expensive, fragmented HR consultancy processes.

### Product positioning

**Aprilo HR — Intelligent HR Operations. Automated Recruitment. Simplified Workforce Management.**

# 2. Target Customer Segments

Aprilo HR will support two primary customer segments.

## 2.1 Direct Business Customers

Target customers:
- Startups.
- Small and medium-sized businesses.
- IT companies.
- Manufacturing companies.
- Retail businesses.
- Growing enterprises.

Problems:
1. No dedicated HR department.
2. Recruitment managed through spreadsheets and email.
3. Employee records scattered across systems.
4. Manual onboarding and document collection.
5. Repeated employee queries.
6. Leave and approval processes managed manually.
7. Expensive external HR services.

Solution:
A complete HR workspace where business owners and HR teams can manage recruitment and HR operations.

## 2.2 HR Consultancy and Recruitment Agencies

Target customers:
- Independent HR consultants.
- Recruitment agencies.
- Staffing companies.
- Payroll and HR administration service providers.
- Outsourced HR departments.

Problems:
1. Multiple clients managed using different spreadsheets.
2. Candidate databases are fragmented.
3. Recruitment reporting is manual.
4. Candidate follow-ups consume recruiter time.
5. Client approvals are difficult to track.
6. Monthly reporting takes significant effort.
7. Recruitment teams lack centralized productivity analytics.

Solution:
A consultancy workspace with multiple client organizations, recruitment pipelines, recruiter assignments, client portals, automated reporting and service management.

## 2.3 Customer Architecture

The product must support these two operating models:

**Model A — Direct Company**  
Company → HR Admin → Recruiter / Manager → Employee / Candidate

**Model B — HR Consultancy**  
HR Consultancy → Client Organizations → HR Teams / Recruiters → Candidates / Employees

A consultancy must be able to work across client organizations without mixing their confidential data.

# 3. Product Modules

| Module | Description | Priority |
|---|---|---|
| Multi-tenant Organization Management | Organizations, consultancy-client relationships, teams and permissions | P0 |
| Recruitment & ATS | Job requisitions, candidates, applications, interviews and offers | P0 |
| AI Recruitment Intelligence | Resume parsing, extraction, matching and screening assistance | P0 |
| Workflow Automation | Triggers, conditions, approvals, notifications and SLA | P0 |
| Document Management | Candidate documents, employee documents and templates | P1 |
| Core HR Management | Employee directory, departments and designations | P1 |
| Onboarding & Offboarding | Checklists, document collection and employee transitions | P2 |
| HR Operations & Employee Self-Service | Leave, WFH, requests, attendance and policy assistance | P2 |

P0 represents the first product foundation and ATS release. P1 and P2 are subsequent deliveries.

# 4. Functional Requirements — Recruitment & ATS

## 4.1 Job Requisition Management
- Create job requisitions with title, department, experience range, employment type, required skills, location, work mode, salary range & ISO currency.
- Assign hiring manager, multiple recruiters (including consultancy recruiters for assigned client vacancies), vacancies count, application questions, and approval workflows.
- Job status lifecycle: `Draft → Pending Approval → Approved → Published → On Hold → Closed`.
- Job revisions tracked; every job belongs to a specific organization.

## 4.2 AI Job Description Generator
- Input: Job title, experience, required skills, department, employment type, location, additional instructions.
- AI output: Job overview, responsibilities, mandatory & preferred qualifications, technical skills, experience requirements, screening questions.
- Recruiter must review and approve before publication.

## 4.3 Candidate Management
- Entry channels: Public career page, recruiter manual entry, resume upload, CSV import, API integration, future job boards, consultancy referrals.
- Profile: Name, email, phone, location, resume, skills, experience, education, employment history, notice period, compensation, source, consent & privacy records.
- Configurable duplicate detection (normalized email/phone/identifiers); never auto-merge based solely on AI similarity.

## 4.4 AI Resume Parser
- Formats: PDF, DOCX, DOC.
- Extracts: Name, email, phone, skills, total experience, employment history, education, certifications, projects, location, notice period.
- Flow: Upload → validation & private storage → text extraction → AI structured extraction → JSON schema validation → confidence assessment → recruiter review/correction → save profile (preserving source references).

## 4.5 AI Resume Matching & Screening
- Configurable scoring weights per job (Defaults: Required skills 35%, Relevant experience 25%, Technical/domain knowledge 20%, Education/certifications 10%, Other criteria 10%).
- Output: Match score, matched skills, missing mandatory skills, experience summary, potential gaps, screening questions, explanation.
- Governance: Decision support only, no automatic rejection based solely on AI, no scoring on protected characteristics, auditable scoring version, recruiter overrides recorded with reasons.

## 4.6 Recruitment Pipeline
- Default stages: `Applied`, `Resume Processing`, `Screening`, `Shortlisted`, `Interview Scheduled`, `Technical Interview`, `HR Interview`, `Final Evaluation`, `Offer Drafted`, `Offer Sent`, `Offer Accepted`, `Hired`, `Rejected`, `Withdrawn`.
- Customizable per organization; every application retains its own pipeline history.

## 4.7 Interview Management
- Schedule interviews (timezone-aware), assign interviewers, configure rounds, send invitations & reminders, record feedback & scorecards, track outcomes, reschedule/cancel.
- Future integrations: Google Calendar, Outlook, MS Teams, Google Meet, Zoom.

## 4.8 Offer Management
- Offer templates with dynamic placeholders, compensation structure, currency, joining date, reporting manager, employment type, expiry, secure acceptance link, revision history, approval workflow, PDF generation, e-signature integration.
- Offer is not treated as approved until authorized by designated approver.

# 5. Public Career Portal
- Branded public careers page per organization (`careers.apriloclient.com` or `apriloinfotech.com/careers/{slug}`) with active vacancies, filters, application forms, resume upload, screening questions, privacy notice, acknowledgement, and secure tracking.
- Consultancies can manage branded career pages for authorized client organizations.

# 6. Multi-Client Consultancy Management
- **Consultancy Workspace:** Dashboard, client organization management, recruiter assignments, client HR contacts, job requisition tracking, candidate submissions, client feedback, performance reporting, client branding.
- **Client Portal:** Submit requirements, approve JDs, view submitted candidates, schedule interviews, provide feedback, approve offers, view progress, download reports (strictly scoped by Consultancy Admin).
- **Consultancy Analytics:** Active clients, active vacancies, candidates submitted, interviews scheduled, offers released, placements, turnaround time, recruiter productivity, client-wise performance.

# 7. Workflow Automation Engine
- **Triggers:** Job created/approved, candidate applied, resume processed, shortlisted, interview scheduled, offer approved/accepted, employee joined, document uploaded, date-based events.
- **Conditions:** Location, department, experience, stage, employee type, approval status, custom fields.
- **Actions:** Create task, assign recruiter, send email/WhatsApp, generate document, request approval, update stage, trigger AI processing, call authorized webhook.
- **Controls:** Retry, timeout, SLA, escalation, idempotency, audit history, manual intervention.

# 8. Future HR Operations Modules
- **8.1 Employee Management:** Employee master, departments, designations, hierarchy, history, probation, documents, digital ID cards, import/export.
- **8.2 Leave & WFH:** Configurable types, policies, balances, holidays, accrual/carry-forward, multi-level approval, cancellation/reversal, team calendar, WFH.
- **8.3 Onboarding:** Candidate-to-employee conversion, document collection/verification, HR/IT/Manager tasks, policy acknowledgement, account activation.
- **8.4 Offboarding:** Resignation, notice period, LWD, clearance workflows, asset return, access revocation, exit interview, relieving/experience letters, FnF preparation.
- **8.5 HR Helpdesk:** Requests, certificates, NOC, reimbursements, assets, confidential grievances, SLA tracking, HR policy AI assistant.

# 9. Technical Architecture
- **System of Record:** Existing Laravel backend (preserve SaaS orgs, subscriptions, Razorpay, auth, RBAC, AI gateway, RAG, WhatsApp, Teams, Audit, Form Builder, SLA engines).
- **Frontend Strategy:**
  - **Laravel Blade:** Existing admin console, platform administration, organization settings, HR configuration, internal operational dashboards.
  - **Next.js + TypeScript:** Recruitment workspace, consultancy portal, client portal, candidate career pages, employee self-service portal.
  - Both consume versioned `/api/v1/hr` Laravel APIs with identical authorization rules.
- **Backend Modules:** Modular Laravel services, domain events, queued jobs, policies, and dedicated controllers (avoid monolith `AdminConsoleController`).

# 10. Proposed Database Architecture
- **Organization & Consultancy:** `hr_consultancies`, `hr_consultancy_clients`, `hr_client_contacts`, `hr_service_assignments`.
- **Recruitment:** `hr_job_postings`, `hr_job_requisitions`, `hr_job_skills`, `hr_candidates`, `hr_candidate_documents`, `hr_candidate_consents`, `hr_applications`, `hr_application_stage_history`, `hr_candidate_screenings`, `hr_interviews`, `hr_interviewers`, `hr_interview_feedback`, `hr_offers`, `hr_offer_approvals`.
- **Automation:** `hr_workflow_definitions`, `hr_workflow_versions`, `hr_workflow_executions`, `hr_workflow_execution_steps`, `hr_workflow_events`, `hr_automation_tasks`, `hr_notification_logs`.
- **Employee Operations:** `hr_departments`, `hr_designations`, `hr_employee_profiles`, `hr_employee_documents`, `hr_leave_types`, `hr_leave_balances`, `hr_leave_requests`, `hr_attendance_logs`, `hr_checklist_templates`, `hr_employee_checklists`.
- **Design Rules:** Explicit org ownership, explicit consultancy-client relationships, distinct candidate vs. application lifecycles, authorization at query/service boundaries, UTC timestamps, ISO currencies, private object storage.

# 11. RBAC and User Roles
Roles: `Super Admin`, `Organization Owner`, `HR Admin`, `HR Recruiter`, `Recruitment Manager`, `Department Manager`, `Consultancy Admin`, `Consultancy Recruiter`, `Client Admin`, `Client Hiring Manager`, `Employee`, `External Candidate`.
Granular permissions + multi-dimensional scoping (Organization, Client Organization, Assigned Recruiter, Assigned Job, Confidentiality, Ownership).

# 12. API Architecture (`/api/v1/hr`)
Versioned REST APIs for Organizations/Consultancies, Jobs, Candidates, Applications, Interviews, Offers, and Workflows, plus rate-limited tokenized public candidate endpoints.

# 13. AI Architecture & Governance
Consumed via existing Aprilo AI gateway: JD Generation, Resume Parsing, Candidate Matching, Screening Assistance, Interview Feedback Summarization, Communication Drafting, Document Extraction. Structured JSON, schema validation, prompt/model versioning, human review, per-tenant usage tracking, zero cross-tenant retrieval.

# 14. Security, Privacy & Global Readiness
Configurable privacy notices, consent records, retention policies, private storage, encryption, access logging, sensitive field permissions, export/deletion workflows, multi-currency, multi-timezone, localization packs (India-first, then US/UK/UAE).

# 15–20. Analytics, NFRs, Roadmap, Sprint Plan, MVP Acceptance Criteria & Ownership Rules
- **Releases:** Release 0 (Stabilization) → Release 1 (Recruitment & ATS MVP) → Release 1.1 (Consultancy Recruitment) → Release 2 (Recruitment Automation) → Release 3 (Core HR) → Release 4 (HR Operations Automation) → Release 5 (Advanced HR).
- **Sprints:** Sprint 1 (Audit & Gap Report) → Sprint 2 (Recruitment Foundation) → Sprint 3 (Resume Intelligence) → Sprint 4 (Recruitment Pipeline) → Sprint 5 (Interview Management) → Sprint 6 (Consultancy Workspace) → Sprint 7 (Pilot & Hardening).
- **Acceptance Criteria:** 20 verifiable end-to-end criteria covering direct & consultancy recruitment, AI explainability, tenant isolation, and zero regression on existing Aprilo SaaS products.
