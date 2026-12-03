package com.lirocha.cleaningservices
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.core.app.ApplicationProvider
import androidx.room.Room
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.flow.first
import org.junit.Test
import org.junit.Assert.*
import org.junit.runner.RunWith
import com.lirocha.cleaningservices.data.*
import android.content.Context
@RunWith(AndroidJUnit4::class)
class CatalogTest {
 @Test fun localCatalogAndDraftSurviveReopen()=runBlocking{
  val c=ApplicationProvider.getApplicationContext<Context>()
  val name="instrumentation-catalog.db";c.deleteDatabase(name)
  try{
   val db=Room.databaseBuilder(c,CatalogDb::class.java,name).build()
   val repo=CatalogRepository(db,c);repo.refreshBundledCatalog();assertEquals(listOf("Residential Cleaning","Commercial Cleaning","Airbnb Cleaning","Deep Cleaning","Move In / Move Out","Post-Construction Cleaning"), repo.services.first().map { it.title });assertEquals(8,repo.cities.first().size)
   repo.save("Manchester","Airbnb Cleaning");db.close()
   val reopened=Room.databaseBuilder(c,CatalogDb::class.java,name).build()
   try{val again=CatalogRepository(reopened,c);assertEquals("Manchester",again.draft.first()?.city);assertEquals("Airbnb Cleaning",again.draft.first()?.service);assertEquals(6,again.services.first().size);again.clear();assertNull(again.draft.first())}finally{reopened.close()}
  }finally{c.deleteDatabase(name)}
 }
 @Test fun notificationChannelExists(){val c=ApplicationProvider.getApplicationContext<Context>();NativeNotifications.channel(c);assertNotNull(c.getSystemService(android.app.NotificationManager::class.java).getNotificationChannel(NativeNotifications.CHANNEL))}
}
