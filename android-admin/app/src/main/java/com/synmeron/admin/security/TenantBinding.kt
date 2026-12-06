package com.synmeron.admin.security

import java.net.URI

enum class Role { owner, staff, viewer }
data class TenantBinding(val origin: String, val organizationId: String) {
    init {
        val u = URI(origin)
        require(u.scheme == "https" && u.rawUserInfo == null && u.rawQuery == null &&
            u.rawFragment == null && u.rawPath.isEmpty() && u.host != null &&
            u.host.matches(Regex("[a-z0-9]+(?:[.-][a-z0-9]+)*")) &&
            (u.port == -1 || u.port in 1..65535) && u.rawAuthority == u.host + if (u.port == -1) "" else ":" + u.port)
        require(organizationId.matches(Regex("[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}")))
    }
}
data class Actor(val id: Long, val role: Role)
data class TenantContext(val id: String, val active: Boolean, val modules: Set<String>, val name: String, val plan: String?, val seats: Long?)
