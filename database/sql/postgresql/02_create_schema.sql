-- NALA IT Helpdesk untuk instalasi baru di PostgreSQL.
-- Jalankan seluruh skrip pada database aplikasi yang kosong sebagai DB_USERNAME aplikasi.
-- Skema dibuat dari migration Laravel sampai 2026_12_10_000002.
-- Instalasi baru menggunakan loa_settings untuk LOA dan jobs serta failed_jobs untuk antrean.
-- Arsip loa_assignments_legacy dan job_batches dikecualikan dari skrip instalasi ini.
-- Data awal memuat level LOA, kategori tiket, dan riwayat migration.
-- Akun kantor dibuat saat login melalui SSO. Aturan persetujuan diaktifkan per divisi.

BEGIN;

SET LOCAL statement_timeout = 0;
SET LOCAL lock_timeout = 0;
SET LOCAL idle_in_transaction_session_timeout = 0;
SET LOCAL client_encoding = 'UTF8';
SET LOCAL standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', true);
SET LOCAL check_function_bodies = false;
SET LOCAL xmloption = content;
SET LOCAL client_min_messages = warning;
SET LOCAL row_security = off;

SET LOCAL default_tablespace = '';

SET LOCAL default_table_access_method = heap;

--
-- Name: approval_delegations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.approval_delegations (
    id bigint NOT NULL,
    delegator_id bigint NOT NULL,
    delegate_id bigint NOT NULL,
    created_by bigint NOT NULL,
    scope character varying(30) DEFAULT 'all'::character varying NOT NULL,
    starts_at timestamp(0) without time zone NOT NULL,
    ends_at timestamp(0) without time zone NOT NULL,
    reason character varying(500) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    notified_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

--
-- Name: approval_delegations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.approval_delegations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: approval_delegations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.approval_delegations_id_seq OWNED BY public.approval_delegations.id;

--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(191) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);

--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(191) NOT NULL,
    owner character varying(191) NOT NULL,
    expiration integer NOT NULL
);

--
-- Name: chat_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.chat_messages (
    id bigint NOT NULL,
    sender_id bigint NOT NULL,
    receiver_id bigint,
    ticket_id bigint,
    message text NOT NULL,
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

--
-- Name: chat_messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.chat_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: chat_messages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.chat_messages_id_seq OWNED BY public.chat_messages.id;

--
-- Name: departments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.departments (
    id bigint NOT NULL,
    name character varying(150) NOT NULL,
    code character varying(50) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    office_division_id character varying(100)
);

--
-- Name: departments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.departments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: departments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.departments_id_seq OWNED BY public.departments.id;

--
-- Name: external_api_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.external_api_logs (
    id bigint NOT NULL,
    service character varying(30) NOT NULL,
    operation character varying(60) NOT NULL,
    method character varying(10) NOT NULL,
    endpoint_path character varying(255) NOT NULL,
    http_status smallint,
    outcome character varying(30) NOT NULL,
    external_user_id character varying(191),
    ticket_id bigint,
    request_id character varying(191),
    duration_ms integer,
    response_payload json,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

--
-- Name: external_api_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.external_api_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: external_api_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.external_api_logs_id_seq OWNED BY public.external_api_logs.id;

--
-- Name: external_loa_transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.external_loa_transactions (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    approval_level character varying(50) NOT NULL,
    external_reference_id character varying(100),
    idempotency_key character varying(64) NOT NULL,
    sync_status character varying(30) DEFAULT 'pending'::character varying NOT NULL,
    decision character varying(30) DEFAULT 'waiting'::character varying NOT NULL,
    dispatched_at timestamp(0) without time zone,
    decided_at timestamp(0) without time zone,
    dispatch_payload_hash character varying(64),
    response_payload json,
    last_error_message text,
    retry_count integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

--
-- Name: external_loa_transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.external_loa_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: external_loa_transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.external_loa_transactions_id_seq OWNED BY public.external_loa_transactions.id;

--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(191) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;

--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(191) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);

--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;

--
-- Name: loa_configuration_audits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.loa_configuration_audits (
    id bigint NOT NULL,
    actor_id bigint NOT NULL,
    entity_type character varying(30) NOT NULL,
    entity_id bigint NOT NULL,
    action character varying(30) NOT NULL,
    before json,
    after json,
    created_at timestamp(0) without time zone NOT NULL
);

--
-- Name: loa_configuration_audits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.loa_configuration_audits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: loa_configuration_audits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.loa_configuration_audits_id_seq OWNED BY public.loa_configuration_audits.id;

--
-- Name: loa_levels; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.loa_levels (
    id bigint NOT NULL,
    code character varying(40) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    allows_skip boolean DEFAULT false NOT NULL
);

--
-- Name: loa_levels_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.loa_levels_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: loa_levels_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.loa_levels_id_seq OWNED BY public.loa_levels.id;

--
-- Name: loa_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.loa_settings (
    id bigint NOT NULL,
    division_name character varying(150) NOT NULL,
    sequence smallint,
    code character varying(40),
    name character varying(100),
    applies_to character varying(10),
    requires_approval boolean,
    reviewer_mode character varying(255) DEFAULT 'unconfigured'::character varying NOT NULL,
    approver_role character varying(50),
    valid_from date,
    valid_to date,
    is_active boolean DEFAULT true NOT NULL,
    notes character varying(500),
    department_id bigint,
    level_id bigint NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT loa_settings_reviewer_mode_check CHECK (reviewer_mode IN ('role', 'skip', 'no_approval', 'unconfigured'))
);

--
-- Name: loa_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.loa_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: loa_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.loa_settings_id_seq OWNED BY public.loa_settings.id;

--
-- Name: meeting_minutes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.meeting_minutes (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    author_id bigint NOT NULL,
    submitted_by_user_id bigint,
    meeting_date timestamp(0) without time zone NOT NULL,
    attendees text,
    attendees_summary text,
    notes text,
    scope_summary text,
    deliverables text,
    target_completion_date date,
    attachment_path character varying(500),
    status character varying(50) DEFAULT 'Menunggu Persetujuan Notulensi'::character varying NOT NULL,
    is_approved_by_it_head boolean DEFAULT false NOT NULL,
    approved_by bigint,
    approved_by_it_head_id bigint,
    approved_at timestamp(0) without time zone,
    approval_notes text,
    revision_comments text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

--
-- Name: meeting_minutes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.meeting_minutes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: meeting_minutes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.meeting_minutes_id_seq OWNED BY public.meeting_minutes.id;

--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(191) NOT NULL,
    batch integer NOT NULL
);

--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;

--
-- Name: notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notifications (
    id uuid NOT NULL,
    type character varying(191) NOT NULL,
    notifiable_type character varying(191) NOT NULL,
    notifiable_id bigint NOT NULL,
    data text NOT NULL,
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(191) NOT NULL,
    token character varying(191) NOT NULL,
    created_at timestamp(0) without time zone
);

--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(191) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);

--
-- Name: ticket_activity_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ticket_activity_logs (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    user_id bigint NOT NULL,
    activity_type character varying(50) DEFAULT 'progress_note'::character varying NOT NULL,
    content text NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

--
-- Name: ticket_activity_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ticket_activity_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: ticket_activity_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ticket_activity_logs_id_seq OWNED BY public.ticket_activity_logs.id;

--
-- Name: ticket_attachments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ticket_attachments (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    uploader_id bigint NOT NULL,
    file_name character varying(255) NOT NULL,
    stored_path character varying(500) NOT NULL,
    file_size_bytes bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

--
-- Name: ticket_attachments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ticket_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: ticket_attachments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ticket_attachments_id_seq OWNED BY public.ticket_attachments.id;

--
-- Name: ticket_audit_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ticket_audit_logs (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    actor_id bigint,
    external_transaction_id bigint,
    action character varying(100) NOT NULL,
    from_status character varying(60),
    to_status character varying(60),
    remarks text,
    comments_or_reason text,
    ip_address character varying(45),
    user_agent text,
    payload_diff json,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

--
-- Name: ticket_audit_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ticket_audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: ticket_audit_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ticket_audit_logs_id_seq OWNED BY public.ticket_audit_logs.id;

--
-- Name: ticket_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ticket_categories (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    description character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

--
-- Name: ticket_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ticket_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: ticket_categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ticket_categories_id_seq OWNED BY public.ticket_categories.id;

--
-- Name: ticket_reviews; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ticket_reviews (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    reviewer_id bigint NOT NULL,
    decision character varying(20) NOT NULL,
    feedback text NOT NULL,
    rating smallint,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

--
-- Name: ticket_reviews_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ticket_reviews_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: ticket_reviews_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ticket_reviews_id_seq OWNED BY public.ticket_reviews.id;

--
-- Name: tickets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tickets (
    id bigint NOT NULL,
    ticket_number character varying(50) NOT NULL,
    requester_id bigint NOT NULL,
    supervisor_id bigint,
    category character varying(100) NOT NULL,
    title character varying(255) NOT NULL,
    description text NOT NULL,
    classification character varying(20),
    priority character varying(20),
    status character varying(60) DEFAULT 'Menunggu Approval Atasan'::character varying NOT NULL,
    assigned_to bigint,
    submitted_at timestamp(0) without time zone,
    approved_by_supervisor_at timestamp(0) without time zone,
    approved_by_it_head_at timestamp(0) without time zone,
    approved_by_kadiv_at timestamp(0) without time zone,
    approved_by_direksi_at timestamp(0) without time zone,
    meeting_scheduled_at timestamp(0) without time zone,
    minutes_submitted_at timestamp(0) without time zone,
    minutes_approved_at timestamp(0) without time zone,
    target_completion_at timestamp(0) without time zone,
    work_started_at timestamp(0) without time zone,
    work_completed_at timestamp(0) without time zone,
    closed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    loa_department_id bigint,
    loa_stage_code character varying(40)
);

--
-- Name: tickets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tickets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: tickets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tickets_id_seq OWNED BY public.tickets.id;

--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    sso_id character varying(191),
    name character varying(191) NOT NULL,
    email character varying(191) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(191),
    role character varying(50) DEFAULT 'requester'::character varying NOT NULL,
    department character varying(100),
    department_id bigint,
    supervisor_id bigint,
    sso_metadata json,
    is_active boolean DEFAULT true NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;

--
-- Name: approval_delegations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_delegations ALTER COLUMN id SET DEFAULT nextval('public.approval_delegations_id_seq'::regclass);

--
-- Name: chat_messages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.chat_messages ALTER COLUMN id SET DEFAULT nextval('public.chat_messages_id_seq'::regclass);

--
-- Name: departments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments ALTER COLUMN id SET DEFAULT nextval('public.departments_id_seq'::regclass);

--
-- Name: external_api_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.external_api_logs ALTER COLUMN id SET DEFAULT nextval('public.external_api_logs_id_seq'::regclass);

--
-- Name: external_loa_transactions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.external_loa_transactions ALTER COLUMN id SET DEFAULT nextval('public.external_loa_transactions_id_seq'::regclass);

--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);

--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);

--
-- Name: loa_configuration_audits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_configuration_audits ALTER COLUMN id SET DEFAULT nextval('public.loa_configuration_audits_id_seq'::regclass);

--
-- Name: loa_levels id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_levels ALTER COLUMN id SET DEFAULT nextval('public.loa_levels_id_seq'::regclass);

--
-- Name: loa_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_settings ALTER COLUMN id SET DEFAULT nextval('public.loa_settings_id_seq'::regclass);

--
-- Name: meeting_minutes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meeting_minutes ALTER COLUMN id SET DEFAULT nextval('public.meeting_minutes_id_seq'::regclass);

--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);

--
-- Name: ticket_activity_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_activity_logs ALTER COLUMN id SET DEFAULT nextval('public.ticket_activity_logs_id_seq'::regclass);

--
-- Name: ticket_attachments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_attachments ALTER COLUMN id SET DEFAULT nextval('public.ticket_attachments_id_seq'::regclass);

--
-- Name: ticket_audit_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_audit_logs ALTER COLUMN id SET DEFAULT nextval('public.ticket_audit_logs_id_seq'::regclass);

--
-- Name: ticket_categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_categories ALTER COLUMN id SET DEFAULT nextval('public.ticket_categories_id_seq'::regclass);

--
-- Name: ticket_reviews id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_reviews ALTER COLUMN id SET DEFAULT nextval('public.ticket_reviews_id_seq'::regclass);

--
-- Name: tickets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tickets ALTER COLUMN id SET DEFAULT nextval('public.tickets_id_seq'::regclass);

--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);

--
-- Data for Name: approval_delegations; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: cache; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: cache_locks; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: chat_messages; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: departments; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: external_api_logs; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: external_loa_transactions; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: failed_jobs; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: jobs; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: loa_configuration_audits; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: loa_levels; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.loa_levels (id, code, is_active, created_at, updated_at, allows_skip) VALUES
	(1, 'submit', true, '2026-11-23 08:59:27', '2026-11-23 08:59:27', false),
	(2, 'supervisor', true, '2026-11-23 08:59:27', '2026-11-23 08:59:27', true),
	(3, 'kabag_divisi', true, '2026-11-23 08:59:27', '2026-11-23 08:59:27', false),
	(4, 'kadiv_it_ops', true, '2026-11-23 08:59:27', '2026-11-23 08:59:27', false),
	(5, 'direksi', true, '2026-11-23 08:59:27', '2026-11-23 08:59:27', false);

--
-- Data for Name: loa_settings; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: meeting_minutes; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: migrations; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.migrations (id, migration, batch) VALUES
	(1, '0001_01_01_000000_create_users_table', 1),
	(2, '0001_01_01_000001_create_cache_table', 1),
	(3, '0001_01_01_000002_create_jobs_table', 1),
	(4, '2026_03_30_100000_create_ticket_categories_table', 1),
	(5, '2026_10_28_000001_create_departments_table', 1),
	(6, '2026_10_28_000002_create_tickets_table', 1),
	(7, '2026_10_28_000003_create_ticket_attachments_table', 1),
	(8, '2026_10_28_000003b_create_external_loa_transactions_table', 1),
	(9, '2026_10_28_000004_create_meeting_minutes_table', 1),
	(10, '2026_10_28_000005_create_ticket_activity_logs_table', 1),
	(11, '2026_10_28_000006_create_ticket_reviews_table', 1),
	(12, '2026_10_28_000007_create_ticket_audit_logs_table', 1),
	(13, '2026_11_04_092000_create_chat_messages_table', 1),
	(14, '2026_11_11_000001_create_notifications_table', 1),
	(15, '2026_11_11_000002_create_approval_delegations_table', 1),
	(16, '2026_11_18_000001_create_external_api_logs_table', 1),
	(17, '2026_11_19_000001_create_loa_levels_table', 1),
	(18, '2026_11_19_000002_create_loa_assignments_table', 1),
	(19, '2026_11_19_000003_add_office_division_id_to_departments_table', 1),
	(20, '2026_11_19_000004_add_department_id_to_loa_assignments_table', 1),
	(21, '2026_11_19_000005_create_loa_configuration_audits_table', 1),
	(22, '2026_11_19_000006_support_optional_spv_in_loa_master', 1),
	(23, '2026_11_20_000001_store_division_stages_in_loa_assignments', 1),
	(24, '2026_11_20_000002_keep_division_rules_in_loa_assignments', 1),
	(25, '2026_11_20_000003_add_approver_role_to_loa_assignments', 1),
	(26, '2026_11_20_000004_create_loa_settings_table', 1),
	(27, '2026_11_20_000005_track_ticket_division_loa_stage', 1),
	(28, '2026_12_10_000001_create_ticket_collaborators_table', 1),
	(29, '2026_12_10_000002_add_meeting_invitations', 1);

--
-- Data for Name: notifications; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: password_reset_tokens; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: sessions; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: ticket_activity_logs; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: ticket_attachments; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: ticket_audit_logs; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: ticket_categories; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.ticket_categories (id, name, description, is_active, created_at, updated_at) VALUES
	(1, 'Hardware', 'Perangkat keras komputer, printer, monitor, proyektor, dll.', true, '2026-11-23 08:58:38', '2026-11-23 08:58:38'),
	(2, 'Software', 'Instalasi, lisensi, atau kendala aplikasi kerja.', true, '2026-11-23 08:58:38', '2026-11-23 08:58:38'),
	(3, 'Jaringan', 'Koneksi internet, Wi-Fi, LAN, VPN, atau perangkat jaringan.', true, '2026-11-23 08:58:38', '2026-11-23 08:58:38'),
	(4, 'Akses Akun', 'Pembuatan akun baru, reset akses, email kantor, atau hak akses folder.', true, '2026-11-23 08:58:38', '2026-11-23 08:58:38'),
	(5, 'Perubahan Sistem', 'Penambahan fitur baru, modifikasi modul, atau integrasi sistem (CR).', true, '2026-11-23 08:58:38', '2026-11-23 08:58:38');

--
-- Data for Name: ticket_reviews; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: tickets; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: -
--

--
-- Name: approval_delegations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.approval_delegations_id_seq', 1, false);

--
-- Name: chat_messages_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.chat_messages_id_seq', 1, false);

--
-- Name: departments_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.departments_id_seq', 1, false);

--
-- Name: external_api_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.external_api_logs_id_seq', 1, false);

--
-- Name: external_loa_transactions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.external_loa_transactions_id_seq', 1, false);

--
-- Name: failed_jobs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.failed_jobs_id_seq', 1, false);

--
-- Name: jobs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.jobs_id_seq', 1, false);

--
-- Name: loa_configuration_audits_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.loa_configuration_audits_id_seq', 1, false);

--
-- Name: loa_levels_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.loa_levels_id_seq', 5, true);

--
-- Name: loa_settings_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.loa_settings_id_seq', 1, false);

--
-- Name: meeting_minutes_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.meeting_minutes_id_seq', 1, false);

--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 29, true);

--
-- Name: ticket_activity_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ticket_activity_logs_id_seq', 1, false);

--
-- Name: ticket_attachments_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ticket_attachments_id_seq', 1, false);

--
-- Name: ticket_audit_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ticket_audit_logs_id_seq', 1, false);

--
-- Name: ticket_categories_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ticket_categories_id_seq', 5, true);

--
-- Name: ticket_reviews_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ticket_reviews_id_seq', 1, false);

--
-- Name: tickets_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.tickets_id_seq', 1, false);

--
-- Name: users_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.users_id_seq', 1, false);

--
-- Name: approval_delegations approval_delegations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_delegations
    ADD CONSTRAINT approval_delegations_pkey PRIMARY KEY (id);

--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);

--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);

--
-- Name: chat_messages chat_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.chat_messages
    ADD CONSTRAINT chat_messages_pkey PRIMARY KEY (id);

--
-- Name: departments departments_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_code_unique UNIQUE (code);

--
-- Name: departments departments_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_name_unique UNIQUE (name);

--
-- Name: departments departments_office_division_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_office_division_id_unique UNIQUE (office_division_id);

--
-- Name: departments departments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_pkey PRIMARY KEY (id);

--
-- Name: external_api_logs external_api_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.external_api_logs
    ADD CONSTRAINT external_api_logs_pkey PRIMARY KEY (id);

--
-- Name: external_loa_transactions external_loa_transactions_idempotency_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.external_loa_transactions
    ADD CONSTRAINT external_loa_transactions_idempotency_key_unique UNIQUE (idempotency_key);

--
-- Name: external_loa_transactions external_loa_transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.external_loa_transactions
    ADD CONSTRAINT external_loa_transactions_pkey PRIMARY KEY (id);

--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);

--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);

--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);

--
-- Name: loa_configuration_audits loa_configuration_audits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_configuration_audits
    ADD CONSTRAINT loa_configuration_audits_pkey PRIMARY KEY (id);

--
-- Name: loa_levels loa_levels_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_levels
    ADD CONSTRAINT loa_levels_code_unique UNIQUE (code);

--
-- Name: loa_levels loa_levels_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_levels
    ADD CONSTRAINT loa_levels_pkey PRIMARY KEY (id);

--
-- Name: loa_settings loa_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_settings
    ADD CONSTRAINT loa_settings_pkey PRIMARY KEY (id);

--
-- Name: meeting_minutes meeting_minutes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meeting_minutes
    ADD CONSTRAINT meeting_minutes_pkey PRIMARY KEY (id);

--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);

--
-- Name: notifications notifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id);

--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);

--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);

--
-- Name: ticket_activity_logs ticket_activity_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_activity_logs
    ADD CONSTRAINT ticket_activity_logs_pkey PRIMARY KEY (id);

--
-- Name: ticket_attachments ticket_attachments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_attachments
    ADD CONSTRAINT ticket_attachments_pkey PRIMARY KEY (id);

--
-- Name: ticket_audit_logs ticket_audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_audit_logs
    ADD CONSTRAINT ticket_audit_logs_pkey PRIMARY KEY (id);

--
-- Name: ticket_categories ticket_categories_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_categories
    ADD CONSTRAINT ticket_categories_name_unique UNIQUE (name);

--
-- Name: ticket_categories ticket_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_categories
    ADD CONSTRAINT ticket_categories_pkey PRIMARY KEY (id);

--
-- Name: ticket_reviews ticket_reviews_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_reviews
    ADD CONSTRAINT ticket_reviews_pkey PRIMARY KEY (id);

--
-- Name: tickets tickets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_pkey PRIMARY KEY (id);

--
-- Name: tickets tickets_ticket_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_ticket_number_unique UNIQUE (ticket_number);

--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);

--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);

--
-- Name: users users_sso_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_sso_id_unique UNIQUE (sso_id);

--
-- Name: chat_messages_receiver_id_read_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX chat_messages_receiver_id_read_at_index ON public.chat_messages USING btree (receiver_id, read_at);

--
-- Name: chat_messages_sender_id_receiver_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX chat_messages_sender_id_receiver_id_created_at_index ON public.chat_messages USING btree (sender_id, receiver_id, created_at);

--
-- Name: delegation_lookup_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX delegation_lookup_index ON public.approval_delegations USING btree (delegator_id, scope, is_active, starts_at, ends_at);

--
-- Name: external_api_logs_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_api_logs_created_at_index ON public.external_api_logs USING btree (created_at);

--
-- Name: external_api_logs_external_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_api_logs_external_user_id_index ON public.external_api_logs USING btree (external_user_id);

--
-- Name: external_api_logs_http_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_api_logs_http_status_index ON public.external_api_logs USING btree (http_status);

--
-- Name: external_api_logs_operation_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_api_logs_operation_index ON public.external_api_logs USING btree (operation);

--
-- Name: external_api_logs_outcome_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_api_logs_outcome_index ON public.external_api_logs USING btree (outcome);

--
-- Name: external_api_logs_service_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_api_logs_service_index ON public.external_api_logs USING btree (service);

--
-- Name: external_api_logs_ticket_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_api_logs_ticket_id_index ON public.external_api_logs USING btree (ticket_id);

--
-- Name: external_loa_transactions_approval_level_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_loa_transactions_approval_level_index ON public.external_loa_transactions USING btree (approval_level);

--
-- Name: external_loa_transactions_decision_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_loa_transactions_decision_index ON public.external_loa_transactions USING btree (decision);

--
-- Name: external_loa_transactions_external_reference_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_loa_transactions_external_reference_id_index ON public.external_loa_transactions USING btree (external_reference_id);

--
-- Name: external_loa_transactions_sync_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX external_loa_transactions_sync_status_index ON public.external_loa_transactions USING btree (sync_status);

--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);

--
-- Name: loa_configuration_audit_lookup; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX loa_configuration_audit_lookup ON public.loa_configuration_audits USING btree (entity_type, entity_id, created_at);

--
-- Name: loa_settings_department_lookup; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX loa_settings_department_lookup ON public.loa_settings USING btree (department_id, level_id, is_active, valid_from, valid_to);

--
-- Name: loa_settings_division_lookup; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX loa_settings_division_lookup ON public.loa_settings USING btree (division_name, level_id, is_active, valid_from, valid_to);

--
-- Name: meeting_minutes_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX meeting_minutes_status_index ON public.meeting_minutes USING btree (status);

--
-- Name: meeting_minutes_ticket_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX meeting_minutes_ticket_id_index ON public.meeting_minutes USING btree (ticket_id);

--
-- Name: notifications_notifiable_type_notifiable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_notifiable_type_notifiable_id_index ON public.notifications USING btree (notifiable_type, notifiable_id);

--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);

--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);

--
-- Name: ticket_activity_logs_ticket_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ticket_activity_logs_ticket_id_index ON public.ticket_activity_logs USING btree (ticket_id);

--
-- Name: ticket_audit_logs_action_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ticket_audit_logs_action_index ON public.ticket_audit_logs USING btree (action);

--
-- Name: ticket_reviews_ticket_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ticket_reviews_ticket_id_index ON public.ticket_reviews USING btree (ticket_id);

--
-- Name: tickets_classification_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tickets_classification_index ON public.tickets USING btree (classification);

--
-- Name: tickets_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tickets_status_index ON public.tickets USING btree (status);

--
-- Name: users_department_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_department_id_index ON public.users USING btree (department_id);

--
-- Name: users_role_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_role_index ON public.users USING btree (role);

--
-- Name: users_supervisor_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_supervisor_id_index ON public.users USING btree (supervisor_id);

--
-- Name: approval_delegations approval_delegations_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_delegations
    ADD CONSTRAINT approval_delegations_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: approval_delegations approval_delegations_delegate_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_delegations
    ADD CONSTRAINT approval_delegations_delegate_id_foreign FOREIGN KEY (delegate_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: approval_delegations approval_delegations_delegator_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.approval_delegations
    ADD CONSTRAINT approval_delegations_delegator_id_foreign FOREIGN KEY (delegator_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: chat_messages chat_messages_receiver_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.chat_messages
    ADD CONSTRAINT chat_messages_receiver_id_foreign FOREIGN KEY (receiver_id) REFERENCES public.users(id) ON DELETE SET NULL;

--
-- Name: chat_messages chat_messages_sender_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.chat_messages
    ADD CONSTRAINT chat_messages_sender_id_foreign FOREIGN KEY (sender_id) REFERENCES public.users(id) ON DELETE CASCADE;

--
-- Name: chat_messages chat_messages_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.chat_messages
    ADD CONSTRAINT chat_messages_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE SET NULL;

--
-- Name: external_loa_transactions external_loa_transactions_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.external_loa_transactions
    ADD CONSTRAINT external_loa_transactions_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE CASCADE;

--
-- Name: loa_configuration_audits loa_configuration_audits_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_configuration_audits
    ADD CONSTRAINT loa_configuration_audits_actor_id_foreign FOREIGN KEY (actor_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: loa_settings loa_settings_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_settings
    ADD CONSTRAINT loa_settings_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: loa_settings loa_settings_department_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_settings
    ADD CONSTRAINT loa_settings_department_id_foreign FOREIGN KEY (department_id) REFERENCES public.departments(id) ON DELETE RESTRICT;

--
-- Name: loa_settings loa_settings_level_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loa_settings
    ADD CONSTRAINT loa_settings_level_id_foreign FOREIGN KEY (level_id) REFERENCES public.loa_levels(id) ON DELETE RESTRICT;

--
-- Name: meeting_minutes meeting_minutes_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meeting_minutes
    ADD CONSTRAINT meeting_minutes_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

--
-- Name: meeting_minutes meeting_minutes_approved_by_it_head_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meeting_minutes
    ADD CONSTRAINT meeting_minutes_approved_by_it_head_id_foreign FOREIGN KEY (approved_by_it_head_id) REFERENCES public.users(id) ON DELETE SET NULL;

--
-- Name: meeting_minutes meeting_minutes_author_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meeting_minutes
    ADD CONSTRAINT meeting_minutes_author_id_foreign FOREIGN KEY (author_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: meeting_minutes meeting_minutes_submitted_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meeting_minutes
    ADD CONSTRAINT meeting_minutes_submitted_by_user_id_foreign FOREIGN KEY (submitted_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;

--
-- Name: meeting_minutes meeting_minutes_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meeting_minutes
    ADD CONSTRAINT meeting_minutes_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE CASCADE;

--
-- Name: ticket_activity_logs ticket_activity_logs_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_activity_logs
    ADD CONSTRAINT ticket_activity_logs_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE CASCADE;

--
-- Name: ticket_activity_logs ticket_activity_logs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_activity_logs
    ADD CONSTRAINT ticket_activity_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: ticket_attachments ticket_attachments_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_attachments
    ADD CONSTRAINT ticket_attachments_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE CASCADE;

--
-- Name: ticket_attachments ticket_attachments_uploader_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_attachments
    ADD CONSTRAINT ticket_attachments_uploader_id_foreign FOREIGN KEY (uploader_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: ticket_audit_logs ticket_audit_logs_actor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_audit_logs
    ADD CONSTRAINT ticket_audit_logs_actor_id_foreign FOREIGN KEY (actor_id) REFERENCES public.users(id) ON DELETE SET NULL;

--
-- Name: ticket_audit_logs ticket_audit_logs_external_transaction_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_audit_logs
    ADD CONSTRAINT ticket_audit_logs_external_transaction_id_foreign FOREIGN KEY (external_transaction_id) REFERENCES public.external_loa_transactions(id) ON DELETE SET NULL;

--
-- Name: ticket_audit_logs ticket_audit_logs_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_audit_logs
    ADD CONSTRAINT ticket_audit_logs_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE CASCADE;

--
-- Name: ticket_reviews ticket_reviews_reviewer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_reviews
    ADD CONSTRAINT ticket_reviews_reviewer_id_foreign FOREIGN KEY (reviewer_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: ticket_reviews ticket_reviews_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ticket_reviews
    ADD CONSTRAINT ticket_reviews_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE CASCADE;

--
-- Name: tickets tickets_assigned_to_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

--
-- Name: tickets tickets_requester_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_requester_id_foreign FOREIGN KEY (requester_id) REFERENCES public.users(id) ON DELETE RESTRICT;

--
-- Name: tickets tickets_supervisor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_supervisor_id_foreign FOREIGN KEY (supervisor_id) REFERENCES public.users(id) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS public.ticket_collaborators (
    ticket_id bigint NOT NULL REFERENCES public.tickets(id) ON DELETE CASCADE,
    user_id bigint NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    PRIMARY KEY (ticket_id, user_id)
);

CREATE INDEX IF NOT EXISTS ticket_collaborators_user_id_index ON public.ticket_collaborators (user_id);

ALTER TABLE ONLY public.meeting_minutes
    ADD COLUMN scheduled_by_id bigint,
    ADD COLUMN meeting_location character varying(500),
    ADD COLUMN meeting_agenda text,
    ADD CONSTRAINT meeting_minutes_scheduled_by_id_foreign FOREIGN KEY (scheduled_by_id) REFERENCES public.users(id) ON DELETE SET NULL;

CREATE TABLE public.meeting_participants (
    meeting_minutes_id bigint NOT NULL REFERENCES public.meeting_minutes(id) ON DELETE CASCADE,
    user_id bigint NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    PRIMARY KEY (meeting_minutes_id, user_id)
);

CREATE INDEX meeting_participants_user_id_index ON public.meeting_participants (user_id);

COMMIT;
