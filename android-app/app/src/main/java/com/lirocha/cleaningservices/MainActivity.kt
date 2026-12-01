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
 fun save(city:String,service:String){viewModelScope.launch{repo.save(city,service)}}
 fun clear(){viewModelScope.launch{repo.clear()}}
}
class MainActivity:ComponentActivity(){
 private val vm:CatalogViewModel by viewModels()
 private val permission=registerForActivityResult(ActivityResultContracts.RequestPermission()){granted->if(granted)NativeNotifications.draftSaved(this)}
 override fun onCreate(savedInstanceState:Bundle?){super.onCreate(savedInstanceState);setContent{
  MaterialTheme(colorScheme=if(isSystemInDarkTheme())darkColorScheme(primary=androidx.compose.ui.graphics.Color(0xFF90D4AF)) else lightColorScheme(primary=androidx.compose.ui.graphics.Color(0xFF176348))){
   val services by vm.services.collectAsStateWithLifecycle()
   val cities by vm.cities.collectAsStateWithLifecycle()
   val draft by vm.draft.collectAsStateWithLifecycle()
   val error by vm.error.collectAsStateWithLifecycle()
   CatalogScreen(services,cities,draft,error,vm::refresh,vm::save,vm::clear,openTracking={startActivity(android.content.Intent(this,TrackingActivity::class.java))}){
    if(Build.VERSION.SDK_INT>=33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=android.content.pm.PackageManager.PERMISSION_GRANTED) permission.launch(Manifest.permission.POST_NOTIFICATIONS)
    else NativeNotifications.draftSaved(this)
   }
  }
 }}
}
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CatalogScreen(services:List<Service>,cities:List<City>,draft:Draft?,error:Boolean,refresh:()->Unit,save:(String,String)->Unit,clear:()->Unit,openTracking:()->Unit={},notify:()->Unit){
 var selectedCity by remember { mutableStateOf("") }
 var selectedService by remember { mutableStateOf("") }
 Scaffold(topBar={TopAppBar(title={Text("Li Rocha Cleaning Services")})}){padding->
  LazyVerticalGrid(columns=GridCells.Adaptive(280.dp),modifier=Modifier.fillMaxSize().padding(padding),contentPadding=PaddingValues(16.dp),horizontalArrangement=Arrangement.spacedBy(12.dp),verticalArrangement=Arrangement.spacedBy(12.dp)){
   item(span={GridItemSpan(maxLineSpan)}){Column(verticalArrangement=Arrangement.spacedBy(8.dp)){
    Text("Cleaning services",style=MaterialTheme.typography.headlineMedium)
    Text("Laboratory build · offline catalog · no live submissions")
    if(error) Text("Catalog import failed. Previously saved data is retained.")
    if(services.isEmpty()) Text("Catalog not available yet.")
    OutlinedButton(onClick=refresh){Text("Refresh local catalog")}
    OutlinedButton(onClick=openTracking){Text("Cleaner live tracking (lab)")}
   }}
   items(services,key={it.position}){s->Card{Column(Modifier.padding(16.dp)){Text(s.title,style=MaterialTheme.typography.titleLarge);Text(s.description);TextButton(onClick={selectedService=s.title}){Text("Select service")}}}}
   item(span={GridItemSpan(maxLineSpan)}){Column(verticalArrangement=Arrangement.spacedBy(8.dp)){
    Text("Service areas",style=MaterialTheme.typography.titleLarge)
    cities.forEach{c-> Row{RadioButton(selected=selectedCity==c.name,onClick={selectedCity=c.name});Text(c.name,modifier=Modifier.padding(top=12.dp))}}
    Text("Selected service: "+selectedService.ifEmpty{"None"})
    Button(onClick={save(selectedCity,selectedService)},enabled=selectedCity in cities.map{it.name} && selectedService in services.map{it.title}){Text("Save local draft")}
    draft?.let{Text("Saved draft: "+it.city+" / "+it.service);Text("Not sent to Li Rocha.");OutlinedButton(onClick=notify){Text("Show local notification")};OutlinedButton(onClick=clear){Text("Delete draft")}}
   }}
  }
 }
}
