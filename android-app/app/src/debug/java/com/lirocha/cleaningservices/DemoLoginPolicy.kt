package com.lirocha.cleaningservices

/** Synthetic offline fixture for the debug build only. Never a portal credential. */
internal object DemoLoginPolicy {
 val enabled = true
 fun accepts(value: String): Boolean = value.trim() == "DEMO-LIROCHA-2026"
}
