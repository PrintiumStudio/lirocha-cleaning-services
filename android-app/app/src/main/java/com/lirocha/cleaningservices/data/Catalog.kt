package com.lirocha.cleaningservices.data

import android.content.Context
import androidx.room.*
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject

@Entity(tableName="services")
data class Service(@PrimaryKey val position:Int, val title:String, val description:String)
@Entity(tableName="cities")
data class City(@PrimaryKey val position:Int, val name:String)
@Entity(tableName="draft")
data class Draft(@PrimaryKey val id:Int=1, val city:String, val service:String)
@Dao
interface CatalogDao {
 @Query("SELECT * FROM services ORDER BY position") fun services():Flow<List<Service>>
 @Query("SELECT * FROM cities ORDER BY position") fun cities():Flow<List<City>>
 @Query("SELECT * FROM draft WHERE id=1") fun draft():Flow<Draft?>
 @Insert(onConflict=OnConflictStrategy.REPLACE) suspend fun putServices(rows:List<Service>)
 @Insert(onConflict=OnConflictStrategy.REPLACE) suspend fun putCities(rows:List<City>)
 @Insert(onConflict=OnConflictStrategy.REPLACE) suspend fun saveDraft(row:Draft)
 @Query("DELETE FROM draft") suspend fun clearDraft()
 @Query("DELETE FROM services") suspend fun clearServices()
 @Query("DELETE FROM cities") suspend fun clearCities()
}
@Database(entities=[Service::class,City::class,Draft::class],version=1,exportSchema=true)
abstract class CatalogDb:RoomDatabase(){abstract fun dao():CatalogDao}
class CatalogRepository(private val db:CatalogDb,private val context:Context){
 val services=db.dao().services()
 val cities=db.dao().cities()
 val draft=db.dao().draft()
 suspend fun refreshBundledCatalog()=withContext(Dispatchers.IO){
  val root=JSONObject(context.assets.open("catalog.json").bufferedReader().use{it.readText()})
  val s=root.getJSONArray("services"); val c=root.getJSONArray("cities")
  val services=(0 until s.length()).map{ i -> s.getJSONObject(i).let{Service(i,it.getString("title"),it.getString("description"))} }
  val cities=(0 until c.length()).map{ City(it,c.getString(it)) }
  require(services.isNotEmpty() && cities.isNotEmpty())
  db.withTransaction { db.dao().clearServices();db.dao().clearCities();db.dao().putServices(services);db.dao().putCities(cities) }
 }
 suspend fun save(city:String,service:String){db.dao().saveDraft(Draft(city=city,service=service))}
 suspend fun clear(){db.dao().clearDraft()}
}
