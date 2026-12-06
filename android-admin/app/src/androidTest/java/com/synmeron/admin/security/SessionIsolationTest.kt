package com.synmeron.admin.security
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.synmeron.admin.MainActivity
import androidx.test.core.app.ActivityScenario
import android.view.WindowManager
import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
@RunWith(AndroidJUnit4::class)
class SessionIsolationTest {
    @Test fun keyAndBinding(){val k=LocalUnlock();try{k.create("scope-a".toByteArray());assertTrue(k.verify("scope-a".toByteArray()));assertFalse(k.verify("scope-b".toByteArray()))}finally{k.clear()}}
    @Test fun keyLoss(){val k=LocalUnlock();k.create("a".toByteArray());k.clear();assertFalse(k.verify("a".toByteArray()))}
    @Test fun secureWindow(){ActivityScenario.launch(MainActivity::class.java).use{it.onActivity{a->assertTrue(a.window.attributes.flags and WindowManager.LayoutParams.FLAG_SECURE!=0)}}}
    @Test fun noPersistentCredentials(){val c=InstrumentationRegistry.getInstrumentation().targetContext;assertEquals("",c.getString(com.synmeron.admin.R.string.core_origin));assertFalse(java.io.File(c.applicationInfo.dataDir,"shared_prefs").walkTopDown().any{it.isFile&&it.readText().contains("Bearer ")})}
}
