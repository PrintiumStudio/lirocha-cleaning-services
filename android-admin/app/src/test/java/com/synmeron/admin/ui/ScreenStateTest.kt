package com.synmeron.admin.ui

import org.junit.Assert.*
import org.junit.Test

class ScreenStateTest {
    @Test fun defaultDashboard() = assertEquals(Destination.DASHBOARD, ScreenState().destination)
    @Test fun disconnected() = assertFalse(ScreenState().connected)
    @Test fun noAuth() = assertFalse(ScreenState().allows(Capability.AUTH))
    @Test fun noCore() = assertFalse(ScreenState().allows(Capability.CORE))
    @Test fun noWrite() = assertFalse(ScreenState().allows(Capability.WRITE))
    @Test fun noCache() = assertFalse(ScreenState().allows(Capability.OFFLINE_DATA))
    @Test fun noSync() = assertFalse(ScreenState().allows(Capability.SYNC))
    @Test fun noHelena() = assertFalse(ScreenState().allows(Capability.HELENA))
    @Test fun allDestinations() { Destination.entries.forEach { assertEquals(it, ScreenState().navigate(it).destination) } }
    @Test fun navigationDoesNotAuthorize() { Destination.entries.forEach { d -> Capability.entries.forEach { assertFalse(ScreenState().navigate(d).allows(it)) } } }
    @Test fun unknownFallback() = assertEquals(Destination.DASHBOARD, ScreenState.restoreDestination("bad"))
    @Test fun nullFallback() = assertEquals(Destination.DASHBOARD, ScreenState.restoreDestination(null))
    @Test fun roundtripDestinations() { Destination.entries.forEach { assertEquals(it, ScreenState.restoreDestination(it.name)) } }
    @Test fun themeToggle() { assertEquals(true, ScreenState().toggleTheme(false).darkOverride); assertEquals(false, ScreenState(darkOverride = true).toggleTheme(true).darkOverride) }
    @Test fun catalogExactAndUnique() { assertEquals(18, ScreenState.moduleIds.size); assertEquals(18, ScreenState.moduleIds.toSet().size); assertEquals("smart-ai", ScreenState.moduleIds.last()) }
}
