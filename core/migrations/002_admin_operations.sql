-- Additive, disposable Core lab only. Initial migration is immutable.
CREATE UNIQUE INDEX admin_one_job_per_estimate ON core.jobs(estimate_id) WHERE estimate_id IS NOT NULL;
CREATE UNIQUE INDEX admin_one_schedule_per_job ON core.schedules(job_id);
GRANT SELECT ON core.clients,core.estimates,core.estimate_rooms,core.jobs,core.schedules TO core_runtime;
GRANT INSERT (name,email,phone) ON core.clients TO core_runtime;
GRANT INSERT (lead_id,client_id,pricing_version_id,city,service,frequency,total_cents,labor_minutes) ON core.estimates TO core_runtime;
GRANT INSERT (estimate_id,room_type,size,heavy,quantity,position) ON core.estimate_rooms TO core_runtime;
GRANT INSERT (estimate_id,client_id) ON core.jobs TO core_runtime;
GRANT INSERT (job_id,starts_at,ends_at,timezone) ON core.schedules TO core_runtime;
GRANT UPDATE (status,client_id,updated_at) ON core.leads,core.estimates TO core_runtime;
GRANT UPDATE (status,updated_at) ON core.jobs TO core_runtime;
GRANT UPDATE (starts_at,ends_at,timezone) ON core.schedules TO core_runtime;
GRANT SELECT (id,actor_id,action,entity_type,entity_id,outcome,created_at) ON core.audit_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.clients_id_seq,core.estimates_id_seq,core.estimate_rooms_id_seq,core.jobs_id_seq,core.schedules_id_seq TO core_runtime;
