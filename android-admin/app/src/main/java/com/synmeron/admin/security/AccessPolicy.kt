package com.synmeron.admin.security

object AccessPolicy {
    fun valid(binding: TenantBinding, context: TenantContext) = context.active && binding.organizationId == context.id
    fun overview(binding: TenantBinding, context: TenantContext, actor: Actor) =
        valid(binding, context) && actor.id in 1..9007199254740991L && "crm" in context.modules
    fun write(): Boolean = false
    fun deadline(start: Long): Long = Math.addExact(start, 3570000L)
    fun live(now: Long, start: Long, deadline: Long) = now >= start && now < deadline
    fun fresh(now: Long, checked: Long) = now >= checked && now - checked < 60000L
    fun same(old: Actor, next: Actor) = old == next
}
