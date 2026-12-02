package com.lirocha.cleaningservices

import android.Manifest
import android.app.Application
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.selection.selectable
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.foundation.lazy.grid.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch
import com.lirocha.cleaningservices.data.*

class CatalogViewModel(app:Application):AndroidViewModel(app){
 private val repo=(app as LiRochaApp).repository
 val services=repo.services.stateIn(viewModelScope,SharingStarted.WhileSubscribed(5000),emptyList())
 val cities=repo.cities.stateIn(viewModelScope,SharingStarted.WhileSubscribed(5000),emptyList())
 val draft=repo.draft.stateIn(viewModelScope,SharingStarted.WhileSubscribed(5000),null)
 private val _error=MutableStateFlow(false)
 val error=_error.asStateFlow()
 fun refresh(){viewModelScope.launch{try{repo.refreshBundledCatalog();_error.value=false}catch(e:kotlinx.coroutines.CancellationException){throw e}catch(e:Exception){_error.value=true}}}
 private val _saving = MutableStateFlow(false)
 val saving = _saving.asStateFlow()
 private val _draftError = MutableStateFlow(false)
 val draftError = _draftError.asStateFlow()
 fun save(city:String,service:String) = changeDraft { repo.save(city,service) }
 fun clear() = changeDraft { repo.clear() }
 private fun changeDraft(action: suspend () -> Unit) {
  if (_saving.value) return
  _saving.value = true
  _draftError.value = false
  viewModelScope.launch {
   try { action() }
   catch (e: kotlinx.coroutines.CancellationException) { throw e }
   catch (_: Exception) { _draftError.value = true }
   finally { _saving.value = false }
  }
 }
}
// SYNMERON brand palette with darker teal for legible actions on light backgrounds.
private val SynmeronLight = lightColorScheme(
 primary = Color(0xFF006A5E), onPrimary = Color.White,
 primaryContainer = Color(0xFFC4F7EF), onPrimaryContainer = Color(0xFF00382F),
 background = Color(0xFFF7F9FC), onBackground = Color(0xFF071426),
 surface = Color.White, onSurface = Color(0xFF071426),
 surfaceVariant = Color(0xFFE4EDF4), onSurfaceVariant = Color(0xFF24445D)
)
private val SynmeronDark = darkColorScheme(
 primary = Color(0xFF00DCC0), onPrimary = Color(0xFF002822),
 primaryContainer = Color(0xFF005047), onPrimaryContainer = Color(0xFFC4F7EF),
 background = Color(0xFF020B19), onBackground = Color(0xFFF7F9FC),
 surface = Color(0xFF071426), onSurface = Color(0xFFF7F9FC),
 surfaceVariant = Color(0xFF192D42), onSurfaceVariant = Color(0xFFC3D3E3)
)
class MainActivity:ComponentActivity(){
 private val vm:CatalogViewModel by viewModels()
 private val permission=registerForActivityResult(ActivityResultContracts.RequestPermission()){granted->if(granted)NativeNotifications.draftSaved(this)}
 override fun onCreate(savedInstanceState:Bundle?){super.onCreate(savedInstanceState);setContent{
  MaterialTheme(colorScheme = if (isSystemInDarkTheme()) SynmeronDark else SynmeronLight) {
   val services by vm.services.collectAsStateWithLifecycle()
   val cities by vm.cities.collectAsStateWithLifecycle()
   val draft by vm.draft.collectAsStateWithLifecycle()
   val error by vm.error.collectAsStateWithLifecycle()
   val saving by vm.saving.collectAsStateWithLifecycle()
   val draftError by vm.draftError.collectAsStateWithLifecycle()
   CatalogScreen(services, cities, draft, error, saving, draftError, vm::refresh, vm::save, vm::clear) {
    if(Build.VERSION.SDK_INT>=33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=android.content.pm.PackageManager.PERMISSION_GRANTED) permission.launch(Manifest.permission.POST_NOTIFICATIONS)
    else NativeNotifications.draftSaved(this)
   }
  }
 }}
}
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CatalogScreen(
 services: List<Service>, cities: List<City>, draft: Draft?, error: Boolean,
 saving: Boolean, draftError: Boolean, refresh: () -> Unit,
 save: (String, String) -> Unit, clear: () -> Unit, notify: () -> Unit
) {
 var selectedCity by rememberSaveable { mutableStateOf("") }
 var selectedService by rememberSaveable { mutableStateOf("") }
 val choiceValid = cities.any { it.name == selectedCity } &&
  services.any { it.title == selectedService }
 val unselected = stringResource(R.string.not_selected)
 Scaffold(
  containerColor = MaterialTheme.colorScheme.background,
  topBar = {
   TopAppBar(
    title = { Text(stringResource(R.string.app_name), style = MaterialTheme.typography.titleMedium) },
    colors = TopAppBarDefaults.topAppBarColors(
     containerColor = Color(0xFF071426), titleContentColor = Color(0xFFF7F9FC)
    )
   )
  }
 ) { padding ->
  LazyVerticalGrid(
   columns = GridCells.Adaptive(280.dp),
   modifier = Modifier.fillMaxSize().padding(padding).testTag("catalog-grid"),
   contentPadding = PaddingValues(16.dp),
   horizontalArrangement = Arrangement.spacedBy(12.dp),
   verticalArrangement = Arrangement.spacedBy(12.dp)
  ) {
   item(key = "intro", span = { GridItemSpan(maxLineSpan) }) {
    Card(colors = CardDefaults.cardColors(containerColor = Color(0xFF071426), contentColor = Color(0xFFF7F9FC))) {
     Column(Modifier.padding(20.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
      Text(stringResource(R.string.powered_by), color = Color(0xFF00DCC0), style = MaterialTheme.typography.labelMedium)
      Text(stringResource(R.string.catalog_title), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.SemiBold)
      Text(stringResource(R.string.catalog_intro))
      Text(stringResource(R.string.laboratory_label), style = MaterialTheme.typography.labelSmall, color = Color(0xFFC3D3E3))
     }
    }
   }
   item(key = "service-heading", span = { GridItemSpan(maxLineSpan) }) {
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
     Text(stringResource(R.string.choose_service), style = MaterialTheme.typography.titleLarge)
     if (error) Text(stringResource(R.string.catalog_error), color = MaterialTheme.colorScheme.error)
     if (services.isEmpty()) Text(stringResource(R.string.catalog_empty))
     if (error || services.isEmpty()) OutlinedButton(onClick = refresh) {
      Text(stringResource(R.string.catalog_refresh))
     }
    }
   }
   items(services, key = { "service-${it.position}" }) { service ->
    val selected = service.title == selectedService
    ElevatedCard(
     colors = CardDefaults.elevatedCardColors(
      containerColor = if (selected) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surface,
      contentColor = if (selected) MaterialTheme.colorScheme.onPrimaryContainer else MaterialTheme.colorScheme.onSurface
     )
    ) {
     Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
      Text(service.title, style = MaterialTheme.typography.titleMedium)
      Text(service.description, style = MaterialTheme.typography.bodyMedium)
      FilterChip(
       selected = selected, onClick = { selectedService = service.title },
       label = { Text(stringResource(R.string.select_service_label, service.title)) },
       modifier = Modifier.testTag("service-${service.position}")
      )
     }
    }
   }
   item(key = "city-heading", span = { GridItemSpan(maxLineSpan) }) {
    Text(stringResource(R.string.choose_city), style = MaterialTheme.typography.titleLarge)
   }
   items(cities, key = { "city-${it.name}" }) { city ->
    val selected = city.name == selectedCity
    Card(colors = CardDefaults.cardColors(
     containerColor = if (selected) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant,
     contentColor = if (selected) MaterialTheme.colorScheme.onPrimaryContainer else MaterialTheme.colorScheme.onSurfaceVariant
    )) {
     Row(
      Modifier.fillMaxWidth().heightIn(min = 48.dp).testTag("city-${city.name}")
       .selectable(selected = selected, role = Role.RadioButton, onClick = { selectedCity = city.name })
       .padding(horizontal = 12.dp, vertical = 8.dp),
      verticalAlignment = androidx.compose.ui.Alignment.CenterVertically,
      horizontalArrangement = Arrangement.spacedBy(10.dp)
     ) {
      RadioButton(selected = selected, onClick = null)
      Text(city.name, style = MaterialTheme.typography.bodyLarge)
     }
    }
   }
   item(key = "review", span = { GridItemSpan(maxLineSpan) }) {
    ElevatedCard(modifier = Modifier.fillMaxWidth().testTag("draft-review")) {
     Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
      Text(stringResource(R.string.review_selection), style = MaterialTheme.typography.titleLarge)
      Text(stringResource(R.string.chosen_service, selectedService.ifEmpty { unselected }))
      Text(stringResource(R.string.chosen_city, selectedCity.ifEmpty { unselected }))
      Button(
       onClick = { save(selectedCity, selectedService) }, enabled = choiceValid && !saving,
       modifier = Modifier.testTag("save-draft")
      ) { Text(stringResource(R.string.save_draft)) }
      if (draftError) Text(
       stringResource(R.string.draft_error),
       color = MaterialTheme.colorScheme.error,
       modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite }
      )
     }
    }
   }
   if (draft != null) item(key = "saved", span = { GridItemSpan(maxLineSpan) }) {
    Card(
     modifier = Modifier.fillMaxWidth().testTag("saved-draft").semantics { liveRegion = LiveRegionMode.Polite },
     colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer,
      contentColor = MaterialTheme.colorScheme.onPrimaryContainer)
    ) {
     Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
      Text(stringResource(R.string.saved_draft), style = MaterialTheme.typography.titleLarge)
      Text(stringResource(R.string.draft_detail, draft.city, draft.service))
      Text(stringResource(R.string.draft_local_only))
      OutlinedButton(onClick = notify, enabled = !saving) { Text(stringResource(R.string.draft_notify)) }
      TextButton(onClick = clear, enabled = !saving) { Text(stringResource(R.string.draft_delete)) }
     }
    }
   }
  }
 }
}
