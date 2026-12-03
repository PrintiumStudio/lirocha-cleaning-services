package com.synmeron.admin

internal object LabAccess {
    val available = true

    fun workspace(id: String): Workspace? = when (id) {
        "A" -> Workspace(id, "Training Workspace A",
            listOf(Estimate("A-101", "Sample residence"), Estimate("A-102", "Sample office")),
            listOf(Crew("A-C1", "Training Crew A")))
        "B" -> Workspace(id, "Training Workspace B",
            listOf(Estimate("B-201", "Sample apartment"), Estimate("B-202", "Sample studio")),
            listOf(Crew("B-C1", "Training Crew B")))
        else -> null
    }
}
