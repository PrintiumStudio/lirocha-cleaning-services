package com.lirocha.cleaningservices

import android.Manifest
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Bundle
import android.widget.*
import androidx.activity.ComponentActivity
import androidx.activity.result.contract.ActivityResultContracts
import androidx.lifecycle.lifecycleScope
import kotlinx.coroutines.*
import org.json.JSONObject
import java.net.URL
import javax.net.ssl.HttpsURLConnection

/** Lab only. Explicit, visible foreground GPS. No background access or location storage. */
class TrackingActivity:ComponentActivity(),LocationListener {
 private lateinit var manager:LocationManager
 private lateinit var token:EditText
 private lateinit var status:TextView
 private var sharing=false
 private var busy=false
 private var latest:Location?=null
 private var bearer=""
 private var generation=0
 private val permission=registerForActivityResult(ActivityResultContracts.RequestMultiplePermissions()){result->
  status.text=if(result[Manifest.permission.ACCESS_FINE_LOCATION]==true) "Permission granted. Tap Start sharing to consent." else "Precise location required."
 }
 override fun onCreate(savedInstanceState:Bundle?){super.onCreate(savedInstanceState)
  manager=getSystemService(LOCATION_SERVICE) as LocationManager
  val layout=LinearLayout(this).apply{orientation=LinearLayout.VERTICAL;setPadding(24,24,24,24)}
  token=EditText(this).apply{hint="Appointment access token";inputType=129;isSaveEnabled=false}
  status=TextView(this).apply{text="Lab: no location sent before you consent. Sharing stops when this screen closes."}
  layout.addView(token);layout.addView(status)
  fun button(label:String,click:()->Unit){layout.addView(Button(this).apply{text=label;setOnClickListener{click()}})}
  button("Connect appointment"){connect()}
  button("Start sharing (consent)"){start()}
  button("Confirm arrival"){val fix=latest;if(sharing&&fix!=null&&fresh(fix))send(body("arrive",fix)){stopGps();status.text="Arrival confirmed"}else status.text="Fresh accurate GPS fix required"}
  button("Start cleaning"){send(JSONObject().put("event","begin")){status.text="Cleaning in progress"}}
  button("Complete cleaning"){send(JSONObject().put("event","complete")){stopGps();bearer="";status.text="Completed"}}
  button("Stop sharing"){
   stopGps()
   if(!busy&&bearer.isNotEmpty())send(JSONObject().put("event","stop")){bearer="";status.text="Sharing stopped"}
   else{endLocal();status.text="GPS stopped locally; server position expires in 60 seconds."}
  }
  setContentView(ScrollView(this).apply{addView(layout)})
 }
 private fun connect():Boolean{
  if(busy||sharing)return false
  if(BuildConfig.TRACKING_ORIGIN.isBlank()){status.text="Lab HTTPS endpoint not configured. No network request sent.";return false}
  if(bearer.isNotEmpty())return true
  val t=token.text.toString()
  if(!t.matches(Regex("[a-f0-9]{64}"))){status.text="Valid appointment token required";return false}
  bearer=t;token.text.clear();status.text="Token loaded in memory. Start sharing or confirm service status.";return true
 }
 private fun start(){
  if(sharing||busy||!connect())return
  if(checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION)!=PackageManager.PERMISSION_GRANTED){permission.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION,Manifest.permission.ACCESS_COARSE_LOCATION));return}
  send(JSONObject().put("event","start").put("consent",true)){
   try{sharing=true;manager.requestLocationUpdates(LocationManager.GPS_PROVIDER,5000L,0f,this);status.text="Sharing GPS while this screen is open"}
   catch(e:Exception){stopGps();status.text="GPS unavailable; no location sent"}
  }
 }
 private fun fresh(l:Location)=l.hasAccuracy()&&l.accuracy<=100f&&System.currentTimeMillis()-l.time in 0L..55000L
 private fun body(event:String,l:Location)=JSONObject().put("event",event).put("lat",l.latitude).put("lon",l.longitude).put("accuracy_m",l.accuracy.toDouble()).put("observed_at",l.time/1000)
 override fun onLocationChanged(location:Location){if(!sharing||!fresh(location))return;latest=location;if(!busy)send(body("position",location)){status.text="GPS shared · ±${location.accuracy.toInt()} m"}}
 private fun stopGps(){sharing=false;latest=null;manager.removeUpdates(this)}
 private fun endLocal(){generation++;stopGps();busy=false;bearer="";token.text.clear()}
 override fun onStop(){super.onStop();endLocal();status.text="Sharing stopped locally. No background tracking."}
 private fun send(body:JSONObject,success:()->Unit){
  if(busy||bearer.isEmpty()||BuildConfig.TRACKING_ORIGIN.isBlank()){status.text="Connect appointment first or wait for current update.";return}
  val t=bearer;val g=generation;busy=true
  lifecycleScope.launch {
   val ok=withContext(Dispatchers.IO){try{
    val url=URL(BuildConfig.TRACKING_ORIGIN+"/v1/tracking/cleaner")
    require(url.protocol=="https"&&url.userInfo==null&&url.query==null&&url.ref==null)
    val c=url.openConnection() as HttpsURLConnection
    try{c.instanceFollowRedirects=false;c.connectTimeout=5000;c.readTimeout=5000;c.requestMethod="POST";c.doOutput=true;c.setRequestProperty("Content-Type","application/json");c.setRequestProperty("Authorization","Bearer "+t);c.outputStream.use{it.write(body.toString().toByteArray(Charsets.UTF_8))};c.responseCode==200}finally{c.disconnect()}
   }catch(e:Exception){false}}
   if(g==generation){busy=false;if(ok)success()else status.text="Update not confirmed; position may be unavailable."}
  }
 }
}
