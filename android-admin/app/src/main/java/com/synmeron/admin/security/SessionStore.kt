package com.synmeron.admin.security

// No token is included in state rendered by Compose, saved state or toString.
class SessionStore {
    class Session(val binding: TenantBinding, val actor: Actor, val context: TenantContext,
                  private val secret: CharArray, val started: Long, val deadline: Long, val generation: Long) {
        fun bearer(): String = String(secret)
        fun erase() { secret.fill('\u0000') }
        override fun toString() = "Session(redacted)"
    }
    private var current: Session? = null
    @Synchronized fun get(): Session? = current
    @Synchronized fun replace(next: Session?) {
        if (current !== next) current?.erase()
        current = next
    }
}
