package com.synmeron.admin.ui

enum class Destination { DASHBOARD, CRM, AGENDA, MODULES, HELENA, SYNC, SETTINGS }
enum class Capability { AUTH, CORE, WRITE, OFFLINE_DATA, SYNC, HELENA }
// Preview capabilities must remain disabled; authenticated state is separate.
data class ScreenState(val destination: Destination = Destination.DASHBOARD, val darkOverride: Boolean? = null) {
    val connected: Boolean get() = false
    fun allows(capability: Capability): Boolean = when(capability) {
        Capability.AUTH, Capability.CORE, Capability.WRITE, Capability.OFFLINE_DATA, Capability.SYNC, Capability.HELENA -> false
    }
    fun navigate(destination: Destination): ScreenState = copy(destination = destination)
    fun toggleTheme(systemDark: Boolean): ScreenState = copy(darkOverride = !(darkOverride ?: systemDark))
    companion object {
        val moduleIds = listOf("crm","home-dna","quote","booking","logistics","coverage","tracking",
            "customer-portal","professional-portal","quality","finance","governance","inventory",
            "academy","airbnb","enterprise","automation","smart-ai")
        fun restoreDestination(value: String?): Destination =
            Destination.entries.firstOrNull { it.name == value } ?: Destination.DASHBOARD
    }
}
