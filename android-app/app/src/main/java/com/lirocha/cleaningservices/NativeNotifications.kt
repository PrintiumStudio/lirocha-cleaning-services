package com.lirocha.cleaningservices

import android.Manifest
import android.app.*
import android.content.*
import android.content.pm.PackageManager
import android.os.Build

object NativeNotifications{
 const val CHANNEL="local_drafts"
 fun channel(context:Context){context.getSystemService(NotificationManager::class.java).createNotificationChannel(NotificationChannel(CHANNEL,"Local drafts",NotificationManager.IMPORTANCE_DEFAULT))}
 fun draftSaved(context:Context){
  if(Build.VERSION.SDK_INT>=33 && context.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED)return
  val manager=context.getSystemService(NotificationManager::class.java)
  if(!manager.areNotificationsEnabled())return
  val open=PendingIntent.getActivity(context,0,Intent(context,MainActivity::class.java),PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
  manager.notify(1,Notification.Builder(context,CHANNEL).setSmallIcon(android.R.drawable.ic_dialog_info).setContentTitle("Draft saved on device").setContentText("No quote request has been sent.").setContentIntent(open).setAutoCancel(true).build())
 }
}
