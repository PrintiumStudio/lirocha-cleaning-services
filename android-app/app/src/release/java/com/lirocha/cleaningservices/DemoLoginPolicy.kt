package com.lirocha.cleaningservices

/** Release never grants access through a local demonstration code. */
internal object DemoLoginPolicy {
 val enabled = false
 @Suppress("UNUSED_PARAMETER")
 fun accepts(value: String): Boolean = false
}
