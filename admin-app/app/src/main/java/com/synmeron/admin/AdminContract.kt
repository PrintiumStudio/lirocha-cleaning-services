package com.synmeron.admin

import java.time.Instant

internal enum class Role(val label: String) {
    OWNER("Owner"), STAFF("Staff"), VIEWER("Viewer")
}

internal data class Identity(val workspace: String, val role: Role)
internal data class Estimate(val id: String, val label: String)
internal data class Crew(val id: String, val label: String)
internal enum class Slot(val label: String, val start: Instant) {
    MORNING("9:00 AM", Instant.parse("2090-02-10T14:00:00Z")),
    MIDDAY("11:00 AM", Instant.parse("2090-02-10T16:00:00Z"))
}
internal data class Job(
    val estimateId: String,
    val slot: Slot? = null,
    val crewId: String? = null,
    val inspected: Boolean = false,
)
internal data class Workspace(
    val id: String,
    val name: String,
    val estimates: List<Estimate>,
    val crews: List<Crew>,
)
internal data class Snapshot(
    val identity: Identity,
    val workspace: Workspace,
    val jobs: List<Job>,
)
internal enum class Outcome(val message: String) {
    SAVED("Saved in this lab session."),
    DENIED("This action is not available for your role."),
    SIGNED_OUT("Sign in to continue."),
    NOT_FOUND("Record not found in this workspace."),
    DUPLICATE("This estimate already has a service."),
    INVALID_STATE("Complete the previous step first."),
    CONFLICT("Another service occupies this slot."),
}
