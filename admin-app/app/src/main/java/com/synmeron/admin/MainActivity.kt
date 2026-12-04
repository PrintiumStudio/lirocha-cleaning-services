package com.synmeron.admin

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val session = AdminSession()
        setContent {
            val endpoints = LabConnection.endpoints
            if (endpoints.isEmpty()) AdminScreen(session) else AdminWorkspaceScreen(endpoints)
        }
    }
}
