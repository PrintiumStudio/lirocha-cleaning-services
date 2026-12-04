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
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

@Composable
internal fun AdminWorkspaceScreen(endpoints: List<LabEndpoint>) {
    val scope = rememberCoroutineScope()
    var endpoint by remember { mutableStateOf(endpoints.first()) }
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var snapshot by remember { mutableStateOf<LabView?>(null) }
    var client by remember { mutableStateOf<AdminConnection?>(null) }
    var busy by remember { mutableStateOf(false) }
    var notice by remember { mutableStateOf("") }
    fun load(clientSelected: AdminConnection, work: () -> LabView) {
        if (busy) return
        busy = true
        snapshot = null
        notice = "Checking lab access…"
        scope.launch {
            val result = withContext(Dispatchers.IO) { runCatching(work) }
            val fresh = result.getOrNull()
            client = if (fresh == null) null else clientSelected
            snapshot = fresh
            notice = if (fresh == null) "Lab access unavailable. Sign in again." else "Lab data refreshed."
            busy = false
        }
    }
    MaterialTheme(colorScheme = darkColorScheme(primary = Color(0xFF74E8C6), onPrimary = Color(0xFF00271F),
        background = Color(0xFF0C1426), onBackground = Color(0xFFF1F6FF))) {
        Surface(color = MaterialTheme.colorScheme.background, modifier = Modifier.fillMaxSize()) {
            Column(Modifier.safeDrawingPadding().verticalScroll(rememberScrollState()).padding(20.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Text("SYNMERON Admin • Connected Lab", style = MaterialTheme.typography.headlineSmall)
                Text("Test companies only • Confirmed operations only")
                if (notice.isNotEmpty()) Text(notice, Modifier.semantics { liveRegion = LiveRegionMode.Polite })
                val current = snapshot
                if (current == null && !busy) {
                    Text("Selected workspace: ${endpoint.label}")
                    endpoints.forEach { choice ->
                        Button(onClick = { endpoint = choice; email = ""; password = ""; notice = "" }) {
                            Text("Select workspace ${choice.label}")
                        }
                    }
                    OutlinedTextField(value = email, onValueChange = { email = it.take(254) },
                        label = { Text("Lab email") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = password, onValueChange = { password = it.take(256) },
                        label = { Text("Lab password") }, singleLine = true, visualTransformation = PasswordVisualTransformation(),
                        modifier = Modifier.fillMaxWidth())
                    Button(enabled = email.isNotBlank() && password.isNotEmpty(), onClick = {
                        val service = AdminConnection(endpoint)
                        val credential = password
                        val username = email.trim()
                        email = ""
                        password = ""
                        load(service) { service.login(username, credential) }
                    }) { Text("Sign in to lab") }
                }
                if (current != null) {
                    Text("Workspace ${endpoint.label} · ${current.role.label}", style = MaterialTheme.typography.titleLarge)
                    Text("Accepted estimates: ${current.acceptedCount}")
                    current.estimateIds.forEach { Text("Estimate #$it") }
                    Text("Upcoming services: ${current.upcoming}")
                    current.starts.forEach { Text("Schedule · $it") }
                    Text("Showing matching records from the first 25 results of each list.")
                    AdminOperationsScreen(current.role, busy) { operation ->
                        val active = client
                        if (active != null && !busy) {
                            busy = true
                            snapshot = null
                            notice = "Submitting confirmed change…"
                            scope.launch {
                                val (outcome, refreshed) = withContext(Dispatchers.IO) {
                                    val result = active.execute(operation)
                                    val fresh = if (result == OperationOutcome.Unconfirmed) null else runCatching { active.load() }.getOrNull()
                                    result to fresh
                                }
                                notice = when (outcome) {
                                    is OperationOutcome.Saved -> if (outcome.recovered) "Verified after connection loss: #${outcome.id}."
                                        else "Verified on server: #${outcome.id}."
                                    is OperationOutcome.Denied -> if (outcome.status == 409) "The server rejected a conflict. Refresh the record."
                                        else "The server did not allow this change."
                                    OperationOutcome.Blocked -> "This change is already submitted or paused."
                                    OperationOutcome.Unconfirmed -> "Outcome unknown. No retry sent. Verify in the web console."
                                }
                                if (refreshed == null) client = null
                                snapshot = refreshed
                                busy = false
                            }
                        }
                    }
                    Button(onClick = { client?.let { active -> load(active) { active.load() } } }) { Text("Refresh") }
                    Button(onClick = {
                        val old = client
                        client = null
                        snapshot = null
                        busy = true
                        notice = "Signing out…"
                        scope.launch {
                            val closed = withContext(Dispatchers.IO) { old?.logout() ?: true }
                            busy = false
                            notice = if (closed) "Signed out." else "Signed out on this device. Lab server did not confirm."
                        }
                    }) { Text("Sign out") }
                }
            }
        }
    }
}
