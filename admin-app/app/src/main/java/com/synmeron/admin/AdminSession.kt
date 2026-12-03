package com.synmeron.admin

/**
 * Model for disposable, synthetic data only. This is not authentication, server
 * authorization, concurrent scheduling, or a representation of a production tenant.
 * The activity confines normal calls to the UI thread; synchronization also makes
 * each guard and update indivisible against another call in this process.
 */
internal class AdminSession {
    private var identity: Identity? = null
    private var workspace: Workspace? = null
    private val jobs = linkedMapOf<String, Job>()

    @Synchronized fun signIn(workspaceId: String, role: Role): Boolean {
        if (identity != null) return false
        val selected = LabAccess.workspace(workspaceId) ?: return false
        workspace = selected
        identity = Identity(selected.id, role)
        return true
    }

    @Synchronized fun signOut() {
        jobs.clear()
        identity = null
        workspace = null
    }

    @Synchronized fun snapshot(): Snapshot? {
        val actor = identity ?: return null
        val active = workspace ?: return null
        return Snapshot(actor, active.copy(estimates = active.estimates.toList(),
            crews = active.crews.toList()), jobs.values.toList())
    }

    @Synchronized fun createService(estimateId: String): Outcome {
        val actor = identity ?: return Outcome.SIGNED_OUT
        if (actor.role == Role.VIEWER) return Outcome.DENIED
        if (workspace?.estimates?.none { it.id == estimateId } != false) return Outcome.NOT_FOUND
        if (jobs.containsKey(estimateId)) return Outcome.DUPLICATE
        jobs[estimateId] = Job(estimateId)
        return Outcome.SAVED
    }

    @Synchronized fun schedule(estimateId: String, slot: Slot): Outcome {
        val actor = identity ?: return Outcome.SIGNED_OUT
        if (actor.role == Role.VIEWER) return Outcome.DENIED
        val job = jobs[estimateId] ?: return Outcome.NOT_FOUND
        if (job.slot != null) return Outcome.INVALID_STATE
        if (jobs.values.any { it.slot == slot }) return Outcome.CONFLICT
        jobs[estimateId] = job.copy(slot = slot)
        return Outcome.SAVED
    }

    @Synchronized fun assign(estimateId: String, crewId: String): Outcome {
        val actor = identity ?: return Outcome.SIGNED_OUT
        if (actor.role == Role.VIEWER) return Outcome.DENIED
        val job = jobs[estimateId] ?: return Outcome.NOT_FOUND
        if (workspace?.crews?.none { it.id == crewId } != false) return Outcome.NOT_FOUND
        if (job.slot == null || job.crewId != null) return Outcome.INVALID_STATE
        jobs[estimateId] = job.copy(crewId = crewId)
        return Outcome.SAVED
    }

    @Synchronized fun inspect(estimateId: String): Outcome {
        val actor = identity ?: return Outcome.SIGNED_OUT
        if (actor.role != Role.OWNER) return Outcome.DENIED
        val job = jobs[estimateId] ?: return Outcome.NOT_FOUND
        if (job.slot == null || job.crewId == null || job.inspected) return Outcome.INVALID_STATE
        jobs[estimateId] = job.copy(inspected = true)
        return Outcome.SAVED
    }
}
