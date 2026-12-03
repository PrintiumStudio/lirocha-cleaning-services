package com.lirocha.cleaningservices

import android.Manifest
import android.app.Application
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.compose.ui.graphics.Color
import androidx.compose.material3.*
import androidx.compose.runtime.getValue
import androidx.core.view.WindowCompat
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
 init { refresh() }
 fun refresh(){viewModelScope.launch{try{repo.refreshBundledCatalog();_error.value=false}catch(e:kotlinx.coroutines.CancellationException){throw e}catch(e:Exception){_error.value=true}}}
 private val _saving = MutableStateFlow(false)
 val saving = _saving.asStateFlow()
 private val _draftError = MutableStateFlow(false)
 val draftError = _draftError.asStateFlow()
 fun save(city:String,service:String,onSaved: () -> Unit) = changeDraft {
  repo.save(city,service)
  onSaved()
 }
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
// SYNMERON dark palette for the approved client design.
private val SynmeronDark = darkColorScheme(
 primary = Color(0xFF00DCC0), onPrimary = Color(0xFF002822),
 primaryContainer = Color(0xFF183C43), onPrimaryContainer = Color(0xFFC4F7EF),
 background = Color(0xFF071426), onBackground = Color(0xFFF7F9FC),
 surface = Color(0xFF102438), onSurface = Color(0xFFF7F9FC),
 surfaceVariant = Color(0xFF152C44), onSurfaceVariant = Color(0xFFC3D3E3),
 outline = Color(0xFF577D9D), outlineVariant = Color(0xFF355773)
)
class MainActivity:ComponentActivity(){
 private val vm:CatalogViewModel by viewModels()
 private val permission=registerForActivityResult(ActivityResultContracts.RequestPermission()){granted->if(granted)NativeNotifications.draftSaved(this)}
 override fun onCreate(savedInstanceState:Bundle?){super.onCreate(savedInstanceState)
  WindowCompat.getInsetsController(window, window.decorView).apply {
   isAppearanceLightStatusBars = false
   isAppearanceLightNavigationBars = false
  }
  setContent{
  MaterialTheme(colorScheme = SynmeronDark) {
   val services by vm.services.collectAsStateWithLifecycle()
   val cities by vm.cities.collectAsStateWithLifecycle()
   val draft by vm.draft.collectAsStateWithLifecycle()
   val error by vm.error.collectAsStateWithLifecycle()
   val saving by vm.saving.collectAsStateWithLifecycle()
   val draftError by vm.draftError.collectAsStateWithLifecycle()
   ClientNavigation(services, cities, draft, error, saving, draftError, vm::refresh, vm::save, vm::clear) {
    if(Build.VERSION.SDK_INT>=33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=android.content.pm.PackageManager.PERMISSION_GRANTED) permission.launch(Manifest.permission.POST_NOTIFICATIONS)
    else NativeNotifications.draftSaved(this)
   }
  }
 }}
}
