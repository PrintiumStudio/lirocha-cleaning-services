package com.synmeron.admin.ui
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import com.synmeron.admin.R
import com.synmeron.admin.data.SessionView
@Composable fun DashboardScreen(state: SessionView, refresh:()->Unit, logout:()->Unit) {
    val ctx=state.tenant?:return
    Column(Modifier.fillMaxSize().safeDrawingPadding().padding(20.dp).verticalScroll(rememberScrollState()),verticalArrangement=Arrangement.spacedBy(12.dp)) {
        Text(ctx.name,style=MaterialTheme.typography.headlineSmall)
        Text(stringResource(R.string.dashboard),modifier=Modifier.testTag("verified_dashboard").semantics{heading()})
        Text(stringResource(R.string.read_only))
        state.overview?.let { o -> listOf(R.string.clients to o.clients,R.string.leads to o.leads,R.string.quotes to o.estimates,R.string.jobs to o.jobs).forEach { (label,value) ->
            Card(Modifier.fillMaxWidth()){Column(Modifier.padding(16.dp)){Text(stringResource(label));Text(value.toString(),style=MaterialTheme.typography.headlineMedium)}}
        } } ?: Text(stringResource(R.string.unavailable))
        Text(stringResource(R.string.modules));ctx.modules.sorted().forEach { Text(it) }
        Text(stringResource(R.string.future_modules))
        OutlinedButton(onClick=refresh,modifier=Modifier.heightIn(min=48.dp).testTag("dashboard_refresh")){Text(stringResource(R.string.refresh))}
        Button(onClick=logout,modifier=Modifier.heightIn(min=48.dp).testTag("logout")){Text(stringResource(R.string.sign_out))}
    }
}
