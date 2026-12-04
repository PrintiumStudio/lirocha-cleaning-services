package com.synmeron.admin

import org.json.JSONArray
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.time.Instant
import java.time.OffsetDateTime
import java.time.ZoneId
import javax.net.ssl.HttpsURLConnection
import javax.net.ssl.SSLSocketFactory
import java.net.URL

internal val tenantIdPattern = Regex("[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}")
internal val tokenPattern = Regex("[a-f0-9]{64}")

internal data class LabEndpoint(
    val label: String,
    val port: Int,
    val tenantId: String,
    val tls: SSLSocketFactory,
) {
    init {
        require((label == "A" && port == 18443) || (label == "B" && port == 18444))
        require(tenantIdPattern.matches(tenantId))
    }
}

internal enum class ReadRoute(val path: String, val post: Boolean = false) {
    CONTEXT("tenant/context"),
    LOGIN("auth/login", true),
    ME("me"),
    OVERVIEW("admin/overview"),
    ESTIMATES("admin/estimates?limit=25&offset=0"),
    SCHEDULES("admin/schedules?limit=25&offset=0"),
    LOGOUT("auth/logout", true),
}
internal data class LabView(
    val role: Role,
    val acceptedCount: Int,
    val upcoming: Int,
    val estimateIds: List<Long>,
    val starts: List<String>,
)
internal class LabUnavailable : IllegalStateException()
private class KnownLabRejection(val status: Int) : IllegalStateException()

internal fun matchesTenant(expected: String, actual: String, active: Boolean, modules: Collection<String>) =
    tenantIdPattern.matches(expected) && expected == actual && active && "crm" in modules

internal fun isLocalScheduleTime(raw: String): Boolean =
    runCatching { OffsetDateTime.parse(raw).toInstant() }.isSuccess

private fun JSONObject.boundedNumber(key: String, limit: Long = 9_007_199_254_740_991L): Long {
    val value = get(key)
    if (value !is Int && value !is Long) throw LabUnavailable()
    return (value as Number).toLong().also { if (it !in 0..limit) throw LabUnavailable() }
}

private fun JSONArray.rows(): List<JSONObject> {
    if (length() > 25) throw LabUnavailable()
    return List(length()) { getJSONObject(it) }
}

internal class AdminConnection(private val endpoint: LabEndpoint) {
    private var token: String? = null
    private var expires = Instant.EPOCH

    private fun call(route: ReadRoute, bearer: String? = null, data: JSONObject? = null): JSONObject =
        request(route.path, route.post, bearer, data)

    private fun request(path: String, post: Boolean, bearer: String?, data: JSONObject? = null): JSONObject {
        if (bearer != null && !tokenPattern.matches(bearer)) throw LabUnavailable()
        val connection = URL("https://127.0.0.1:${endpoint.port}/api/v1/${path}")
            .openConnection() as HttpsURLConnection
        try {
            connection.sslSocketFactory = endpoint.tls
            connection.instanceFollowRedirects = false
            connection.requestMethod = if (post) "POST" else "GET"
            connection.connectTimeout = 4_000
            connection.readTimeout = 7_000
            connection.useCaches = false
            connection.setRequestProperty("Accept", "application/json")
            bearer?.let { connection.setRequestProperty("Authorization", "Bearer $it") }
            if (post) {
                val bytes = (data ?: JSONObject()).toString().toByteArray(Charsets.UTF_8)
                if (bytes.size > 4096) throw LabUnavailable()
                connection.doOutput = true
                connection.setFixedLengthStreamingMode(bytes.size)
                connection.setRequestProperty("Content-Type", "application/json")
                connection.outputStream.use { it.write(bytes) }
            }
            val status = connection.responseCode
            if (status in setOf(400, 401, 403, 404, 409, 415, 422, 429)) throw KnownLabRejection(status)
            if (status !in setOf(200, 201) ||
                connection.contentType?.substringBefore(';') != "application/json" ||
                connection.getHeaderField("Cache-Control") != "no-store") throw LabUnavailable()
            return connection.inputStream.use { input ->
                val out = ByteArrayOutputStream()
                val buffer = ByteArray(4096)
                while (true) {
                    val n = input.read(buffer)
                    if (n < 0) break
                    if (out.size() + n > 262144) throw LabUnavailable()
                    out.write(buffer, 0, n)
                }
                JSONObject(out.toByteArray().toString(Charsets.UTF_8))
            }
        } finally { connection.disconnect() }
    }

    private fun checkWorkspace() {
        val context = call(ReadRoute.CONTEXT)
        val modules = context.getJSONArray("effective_modules")
        if (modules.length() > 18 || !matchesTenant(
                endpoint.tenantId, context.getString("organization_id"), context.getBoolean("active"),
                List(modules.length()) { modules.getString(it) }
            )
        ) throw LabUnavailable()
    }

    @Synchronized fun login(email: String, password: String): LabView = guarded {
        if (token != null || email.length !in 3..254 || password.length !in 1..256) throw LabUnavailable()
        checkWorkspace()
        val auth = call(ReadRoute.LOGIN, data = JSONObject().put("email", email).put("password", password))
        val candidate = auth.getString("token")
        if (!tokenPattern.matches(candidate) || auth.boundedNumber("expires_in") != 3600L) throw LabUnavailable()
        token = candidate
        expires = Instant.now().plusSeconds(3600)
        load()
    }

    @Synchronized fun load(): LabView = guarded {
        val current = token ?: throw LabUnavailable()
        if (!Instant.now().isBefore(expires)) throw LabUnavailable()
        checkWorkspace()
        val roleName = call(ReadRoute.ME, current).getString("role")
        val role = Role.entries.firstOrNull { it.name.equals(roleName, ignoreCase = true) } ?: throw LabUnavailable()
        val overview = call(ReadRoute.OVERVIEW, current)
        val rawEstimates = overview.get("estimates")
        val accepted = when (rawEstimates) {
            is JSONObject -> if (rawEstimates.has("accepted")) rawEstimates.boundedNumber("accepted", Int.MAX_VALUE.toLong()).toInt() else 0
            is JSONArray -> if (rawEstimates.length() == 0) 0 else throw LabUnavailable()
            else -> throw LabUnavailable()
        }
        val upcoming = overview.boundedNumber("upcoming", Int.MAX_VALUE.toLong()).toInt()
        val estimates = call(ReadRoute.ESTIMATES, current).getJSONArray("items").rows()
            .filter { it.getString("status") == "accepted" }
            .map { it.boundedNumber("id").also { id -> if (id == 0L) throw LabUnavailable() } }
        val schedules = call(ReadRoute.SCHEDULES, current).getJSONArray("items").rows()
            .map {
                val time = it.getString("starts_at")
                if (!isLocalScheduleTime(time)) throw LabUnavailable()
                OffsetDateTime.parse(time).atZoneSameInstant(ZoneId.of("America/New_York")).toOffsetDateTime().toString()
            }
        checkWorkspace()
        if (call(ReadRoute.ME, current).getString("role") != roleName) throw LabUnavailable()
        LabView(role, accepted, upcoming, estimates, schedules)
    }

    @Synchronized fun logout(): Boolean {
        val oldToken = token
        clear()
        if (oldToken == null) return true
        return runCatching {
            checkWorkspace()
            call(ReadRoute.LOGOUT, oldToken).getBoolean("success")
        }.getOrDefault(false)
    }


    @Synchronized fun execute(operation: AdminOperation): OperationOutcome {
        val current = token ?: return OperationOutcome.Denied(401)
        var resultId: Long? = null
        var submitted = false
        fun checkActor() {
            if (!Instant.now().isBefore(expires)) throw KnownLabRejection(401)
            checkWorkspace()
            val name = call(ReadRoute.ME, current).getString("role")
            if (operation.kind.roles.none { it.name.equals(name, ignoreCase = true) }) throw KnownLabRejection(403)
        }
        try {
            checkActor()
            if (!ProcessOperations.ledger.begin(endpoint.tenantId, operation)) return OperationOutcome.Blocked
            submitted = true
            val answer = request(operation.path, true, current, operation.body())
            resultId = requireId(answer.boundedNumber("id"))
            val verified = verifyOperation(current, operation, resultId) ?: throw LabUnavailable()
            checkActor()
            return OperationOutcome.Saved(verified)
        } catch (error: Exception) {
            if (error is KnownLabRejection && (!submitted || (resultId == null && error.status in setOf(400, 403, 404, 409, 415, 422, 429)))) {
                if (submitted) ProcessOperations.ledger.rejected(endpoint.tenantId, operation)
                if (error.status in setOf(401, 403)) clear()
                return OperationOutcome.Denied(error.status)
            }
            if (!submitted) { clear(); return OperationOutcome.Denied(401) }
            val recovered = runCatching {
                checkActor()
                val confirmed = verifyOperation(current, operation, resultId)
                checkActor()
                confirmed
            }.getOrNull()
            if (recovered != null) return OperationOutcome.Saved(recovered, recovered = true)
            ProcessOperations.ledger.hold(endpoint.tenantId)
            clear()
            return OperationOutcome.Unconfirmed
        }
    }

    private fun verifyOperation(token: String, operation: AdminOperation, responseId: Long?): Long? {
        fun get(path: String) = request(path, false, token)
        return when (operation.kind) {
            OperationKind.CREATE -> {
                val direct = responseId?.let { get("admin/jobs/$it") }
                val row = direct ?: get("admin/jobs?limit=25&offset=0").getJSONArray("items").rows()
                    .singleOrNull { it.optLong("estimate_id", -1) == operation.id }
                row?.takeIf { it.optLong("estimate_id", -1) == operation.id }?.boundedNumber("id")?.let(::requireId)
            }
            OperationKind.SCHEDULE -> {
                val row = get("admin/jobs/${operation.id}")
                val schedule = row.optJSONObject("schedule")
                fun equivalent(a: String, b: String) =
                    OffsetDateTime.parse(a).toInstant() == OffsetDateTime.parse(b).toInstant()
                if (row.optString("status") == "scheduled" && schedule != null &&
                    equivalent(schedule.getString("starts_at"), operation.start) &&
                    equivalent(schedule.getString("ends_at"), operation.end)) operation.id else null
            }
            OperationKind.ASSIGN -> {
                get("admin/governance/assignments?limit=25&offset=0").getJSONArray("items").rows()
                    .singleOrNull { it.optLong("job_id", -1) == operation.id &&
                        it.optLong("team_id", -1) == operation.secondary }
                    ?.boundedNumber("id")?.let(::requireId)
            }
            OperationKind.INSPECT -> {
                if (responseId == null) null else {
                    val row = request("admin/quality/get", true, token, JSONObject().put("inspection_id", responseId))
                    if (row.optLong("id") == responseId && row.optLong("job_id", -1) == operation.id &&
                        row.optLong("property_id", -1) == operation.secondary &&
                        row.optString("phase") == "open") responseId else null
                }
            }
        }
    }

    private fun clear() { token = null; expires = Instant.EPOCH }

    private inline fun <T> guarded(op: () -> T): T = try { op() } catch (_: Exception) {
        clear()
        throw LabUnavailable()
    }
}
