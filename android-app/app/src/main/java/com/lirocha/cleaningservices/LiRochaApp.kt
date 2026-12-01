package com.lirocha.cleaningservices

import android.app.Application
import androidx.room.Room
import androidx.work.*
import android.content.Context
import com.lirocha.cleaningservices.data.*

class LiRochaApp:Application(){
 val db by lazy { Room.databaseBuilder(this,CatalogDb::class.java,"catalog.db").build() }
 val repository by lazy { CatalogRepository(db,this) }
 override fun onCreate(){super.onCreate();NativeNotifications.channel(this)
  WorkManager.getInstance(this).enqueueUniqueWork("catalog-import",ExistingWorkPolicy.KEEP,OneTimeWorkRequestBuilder<CatalogWorker>().build())
 }
}
class CatalogWorker(context:Context,params:WorkerParameters):CoroutineWorker(context,params){
 override suspend fun doWork():Result = try{
  (applicationContext as LiRochaApp).repository.refreshBundledCatalog(); Result.success()
 }catch(e:kotlinx.coroutines.CancellationException){throw e}catch(e:Exception){Result.failure()}
}
