package com.synmeron.admin

import org.json.JSONObject
import java.time.OffsetDateTime
import java.time.ZoneId
import java.util.UUID
import java.util.concurrent.ConcurrentHashMap

internal enum class OperationKind(val title: String, val roles: Set<Role>) {
    CREATE("Create service", setOf(Role.OWNER, Role.STAFF)),
    SCHEDULE("Schedule service", setOf(Role.OWNER, Role.STAFF)),
    ASSIGN("Assign first crew", setOf(Role.OWNER, Role.STAFF)),
    INSPECT("Open inspection", setOf(Role.OWNER)),
}
internal fun requireId(id: Long): Long = id.also { require(it in 1..9_007_199_254_740_991L) }
internal fun easternInterval(start: String, end: String): Pair<String, String> {
    val zone = ZoneId.of("America/New_York")
    fun checked(text: String): OffsetDateTime {
        require(Regex("\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}[+-]\\d{2}:\\d{2}").matches(text))
        return OffsetDateTime.parse(text).also {
            require(it.year in 2020..2099 && zone.rules.isValidOffset(it.toLocalDateTime(), it.offset))
        }
    }
    val a = checked(start)
    val b = checked(end)
    require(b.isAfter(a))
    return start to end
}
internal data class AdminOperation(
    val kind: OperationKind,
    val id: Long,
    val secondary: Long? = null,
    val start: String = "",
    val end: String = "",
    val requestKey: UUID = UUID.randomUUID(),
) {
    init {
        requireId(id)
        if (kind == OperationKind.ASSIGN || kind == OperationKind.INSPECT) requireId(requireNotNull(secondary))
        else require(secondary == null)
        if (kind == OperationKind.SCHEDULE) easternInterval(start, end)
        else require(start.isEmpty() && end.isEmpty())
    }
    val path: String get() = when (kind) {
        OperationKind.CREATE -> "admin/jobs"
        OperationKind.SCHEDULE -> "admin/jobs/$id/schedule"
        OperationKind.ASSIGN -> "admin/governance/assignments"
        OperationKind.INSPECT -> "admin/quality/create"
    }
    val preview: String get() = when (kind) {
        OperationKind.CREATE -> "Accepted estimate #$id"
        OperationKind.SCHEDULE -> "Service #$id · $start to $end · Eastern time"
        OperationKind.ASSIGN -> "Service #$id · Crew #$secondary"
        OperationKind.INSPECT -> "Service #$id · Property #$secondary"
    }
    fun body(): JSONObject = when (kind) {
        OperationKind.CREATE -> JSONObject().put("estimate_id", id)
        OperationKind.SCHEDULE -> JSONObject().put("expected_status", "pending").put("starts_at", start)
            .put("ends_at", end).put("timezone", "America/New_York")
        OperationKind.ASSIGN -> JSONObject().put("job_id", id).put("team_id", secondary)
            .put("expected_team_id", JSONObject.NULL)
        OperationKind.INSPECT -> JSONObject().put("job_id", id).put("property_id", secondary)
            .put("request_key", requestKey.toString())
    }
}
internal sealed interface OperationOutcome {
    data class Saved(val id: Long, val recovered: Boolean = false) : OperationOutcome
    data class Denied(val status: Int) : OperationOutcome
    data object Unconfirmed : OperationOutcome
    data object Blocked : OperationOutcome
}
internal class OperationLedger {
    private val seen = ConcurrentHashMap.newKeySet<String>()
    private val paused = ConcurrentHashMap.newKeySet<String>()

    fun begin(tenant: String, operation: AdminOperation): Boolean {
        if (tenant in paused) return false
        return seen.add(key(tenant, operation))
    }
    private fun key(tenant: String, op: AdminOperation) = "$tenant:${op.kind}:${op.id}"
    fun rejected(tenant: String, op: AdminOperation) { seen.remove(key(tenant, op)) }
    fun hold(tenant: String) { paused.add(tenant) }
}
internal object ProcessOperations { val ledger = OperationLedger() }
