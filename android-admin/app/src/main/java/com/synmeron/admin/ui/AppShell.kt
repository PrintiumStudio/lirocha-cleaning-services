package com.synmeron.admin.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import com.synmeron.admin.R

private fun Destination.title(): Int = when(this) {
    Destination.DASHBOARD -> R.string.dashboard
    Destination.CRM -> R.string.crm
    Destination.AGENDA -> R.string.agenda
    Destination.MODULES -> R.string.modules
    Destination.HELENA -> R.string.helena
    Destination.SYNC -> R.string.sync
    Destination.SETTINGS -> R.string.settings
}
private fun Destination.detail(): Int = when(this) {
    Destination.DASHBOARD -> R.string.dashboard_detail
    Destination.CRM -> R.string.crm_detail
    Destination.AGENDA -> R.string.agenda_detail
    Destination.MODULES -> R.string.modules_detail
    Destination.HELENA -> R.string.helena_detail
    Destination.SYNC -> R.string.sync_detail
    Destination.SETTINGS -> R.string.settings_detail
}
private val moduleTitles = listOf(R.string.crm,R.string.module_home,R.string.module_quote,R.string.module_booking,
    R.string.module_logistics,R.string.module_coverage,R.string.module_tracking,R.string.module_customer,
    R.string.module_professional,R.string.module_quality,R.string.module_finance,R.string.module_governance,
    R.string.module_inventory,R.string.module_academy,R.string.module_airbnb,R.string.module_enterprise,
    R.string.module_automation,R.string.module_ai)
// Unconfigured 13A preview only. Configured sessions use LoginScreen/DashboardScreen.
@Composable fun AppShell() {
    var selection by rememberSaveable { mutableStateOf(Destination.DASHBOARD.name) }
    var darkOverride by rememberSaveable { mutableStateOf<Boolean?>(null) }
    val destination = ScreenState.restoreDestination(selection)
    val systemDark = isSystemInDarkTheme()
    val state = ScreenState(destination, darkOverride)
    BackHandler(enabled = destination != Destination.DASHBOARD) { selection = Destination.DASHBOARD.name }
    SynmeronTheme(darkOverride ?: systemDark) {
        Surface(modifier = Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.background) {
            BoxWithConstraints(Modifier.fillMaxSize().safeDrawingPadding()) {
                val expanded = maxWidth >= 720.dp
                if (expanded) {
                    Row(Modifier.fillMaxSize().padding(24.dp), horizontalArrangement = Arrangement.spacedBy(24.dp)) {
                        Column(Modifier.width(240.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            BrandHeader()
                            Navigation(destination) { selection = state.navigate(it).destination.name }
                        }
                        Content(destination, Modifier.weight(1f)) { darkOverride = state.toggleTheme(systemDark).darkOverride }
                    }
                } else {
                    Column(Modifier.fillMaxSize().padding(horizontal = 16.dp).verticalScroll(rememberScrollState()),
                        verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        BrandHeader()
                        Navigation(destination) { selection = state.navigate(it).destination.name }
                        ContentBody(destination) { darkOverride = state.toggleTheme(systemDark).darkOverride }
                        Spacer(Modifier.height(16.dp))
                    }
                }
            }
        }
    }
}
@Composable private fun BrandHeader() {
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text(stringResource(R.string.app_name), style = MaterialTheme.typography.headlineSmall,
            color = MaterialTheme.colorScheme.primary, modifier = Modifier.semantics { heading() })
        Text(stringResource(R.string.eyebrow), style = MaterialTheme.typography.labelMedium)
        Text(stringResource(R.string.preview), modifier = Modifier.testTag("preview_status"),
            color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}
@OptIn(ExperimentalLayoutApi::class)
@Composable private fun Navigation(selected: Destination, select: (Destination) -> Unit) {
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Destination.entries.forEach { item ->
            FilterChip(selected = selected == item, onClick = { select(item) },
                label = { Text(stringResource(item.title())) },
                modifier = Modifier.heightIn(min = 48.dp).testTag("nav_" + item.name))
        }
    }
}
@Composable private fun Content(destination: Destination, modifier: Modifier, toggle: () -> Unit) {
    Column(modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        ContentBody(destination, toggle)
    }
}
@Composable private fun ContentBody(destination: Destination, toggle: () -> Unit) {
    Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Text(stringResource(destination.title()), style = MaterialTheme.typography.headlineMedium,
            modifier = Modifier.testTag("screen_" + destination.name).semantics { heading() })
        Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(stringResource(R.string.stage_label), color = MaterialTheme.colorScheme.primary,
                    style = MaterialTheme.typography.labelLarge)
                Text(stringResource(destination.detail()), modifier = Modifier.testTag("detail_" + destination.name))
                Text(stringResource(R.string.unavailable), modifier = Modifier.testTag("unavailable"))
            }
        }
        when(destination) {
            Destination.DASHBOARD -> listOf(R.string.clients,R.string.leads,R.string.quotes,R.string.jobs).forEach { Placeholder(it) }
            Destination.MODULES -> moduleTitles.forEachIndexed { i, title ->
                Card(Modifier.fillMaxWidth().testTag("module_" + ScreenState.moduleIds[i])) {
                    Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(title), Modifier.weight(1f))
                        Text(stringResource(R.string.unavailable), style = MaterialTheme.typography.labelMedium)
                    }
                }
            }
            Destination.SETTINGS -> OutlinedButton(onClick = toggle, modifier = Modifier.heightIn(min = 48.dp).testTag("theme_toggle")) {
                Text(stringResource(R.string.theme_toggle))
            }
            else -> Unit
        }
        Text(stringResource(R.string.preview_detail), color = MaterialTheme.colorScheme.onSurfaceVariant,
            style = MaterialTheme.typography.bodyMedium)
    }
}
@Composable private fun Placeholder(title: Int) {
    Card(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(stringResource(title), style = MaterialTheme.typography.labelLarge)
            Text("—", style = MaterialTheme.typography.headlineMedium)
        }
    }
}
