package com.synmeron.admin

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp

private val colors = darkColorScheme(
    primary = Color(0xFF74E8C6), onPrimary = Color(0xFF00271F),
    background = Color(0xFF0C1426), surface = Color(0xFF15233A),
    onBackground = Color(0xFFF1F6FF), onSurface = Color(0xFFF1F6FF),
    outline = Color(0xFF9CABC2),
)

@Composable
internal fun AdminScreen(session: AdminSession) {
    var data by remember { mutableStateOf(session.snapshot()) }
    var selected by remember { mutableStateOf("A") }
    var message by remember { mutableStateOf("") }
    val scroll = rememberScrollState()
    LaunchedEffect(data?.identity) { scroll.scrollTo(0) }

    fun apply(action: () -> Outcome) {
        message = action().message
        data = session.snapshot()
    }

    MaterialTheme(colorScheme = colors) {
        Surface(color = MaterialTheme.colorScheme.background, modifier = Modifier.fillMaxSize()) {
            Column(
                modifier = Modifier.safeDrawingPadding().verticalScroll(scroll).padding(20.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                Text("S Y N M E R O N", style = MaterialTheme.typography.labelLarge, color = colors.primary)
                Text("Admin Lab", style = MaterialTheme.typography.headlineLarge, modifier = Modifier.semantics { heading() })
                Text("Training data only. No connection to real accounts.")
                if (!LabAccess.available) {
                    Text("This build does not support lab access.")
                } else {
                    val state = data
                    if (state == null) {
                        Text("Choose a training workspace and role", style = MaterialTheme.typography.titleLarge)
                        listOf("A", "B").forEach { workspace ->
                            OutlinedButton(
                                onClick = { selected = workspace; message = "" },
                                modifier = Modifier.fillMaxWidth(),
                            ) { Text(if (selected == workspace) "Workspace $workspace (selected)" else "Workspace $workspace") }
                        }
                        Role.entries.forEach { role ->
                            Button(onClick = {
                                if (session.signIn(selected, role)) {
                                    message = ""
                                    data = session.snapshot()
                                }
                            }, modifier = Modifier.fillMaxWidth()) { Text("Enter as ${role.label}") }
                        }
                    } else {
                        Text(state.workspace.name, style = MaterialTheme.typography.titleLarge)
                        Text("${state.identity.role.label} • February 10, 2090 • Eastern time")
                        OutlinedButton(onClick = {
                            session.signOut()
                            data = null
                            selected = "A"
                            message = ""
                        }) { Text("Sign out") }
                        if (message.isNotEmpty()) Text(
                            message,
                            modifier = Modifier.testTag("outcome").semantics { liveRegion = LiveRegionMode.Polite },
                        )
                        Text("Accepted estimates", style = MaterialTheme.typography.titleLarge, modifier = Modifier.semantics { heading() })
                        state.workspace.estimates.forEach { estimate ->
                            val job = state.jobs.singleOrNull { it.estimateId == estimate.id }
                            val write = state.identity.role != Role.VIEWER
                            Card(modifier = Modifier.fillMaxWidth()) {
                                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Text(estimate.label, style = MaterialTheme.typography.titleMedium)
                                    Text("Accepted estimate • ${estimate.id}")
                                    when {
                                        job == null -> {
                                            if (write) Button(onClick = { apply { session.createService(estimate.id) } },
                                                modifier = Modifier.testTag("create-${estimate.id}")) { Text("Create service") }
                                        }
                                        job.slot == null -> {
                                            Text("Service created • Awaiting schedule")
                                            if (write) Slot.entries.forEach { slot ->
                                                OutlinedButton(onClick = { apply { session.schedule(estimate.id, slot) } },
                                                    modifier = Modifier.testTag("slot-${estimate.id}-${slot.name}")) { Text("Schedule ${slot.label}") }
                                            }
                                        }
                                        job.crewId == null -> {
                                            Text("Scheduled • ${job.slot.label}")
                                            if (write) state.workspace.crews.forEach { crew ->
                                                OutlinedButton(onClick = { apply { session.assign(estimate.id, crew.id) } },
                                                    modifier = Modifier.testTag("assign-${estimate.id}")) { Text("Assign ${crew.label}") }
                                            }
                                        }
                                        else -> {
                                            val crew = state.workspace.crews.single { it.id == job.crewId }
                                            Text("Scheduled • ${job.slot.label} • ${crew.label}")
                                            if (job.inspected) Text("Inspection recorded", modifier = Modifier.testTag("inspected-${estimate.id}"))
                                            else if (state.identity.role == Role.OWNER) Button(
                                                onClick = { apply { session.inspect(estimate.id) } },
                                                modifier = Modifier.testTag("inspect-${estimate.id}"),
                                            ) { Text("Record inspection") }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
