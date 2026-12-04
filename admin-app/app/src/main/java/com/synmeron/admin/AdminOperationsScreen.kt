package com.synmeron.admin

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.Button
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp

@Composable
internal fun AdminOperationsScreen(role: Role, busy: Boolean, submit: (AdminOperation) -> Unit) {
    if (role == Role.VIEWER) return
    var kind by remember { mutableStateOf<OperationKind?>(null) }
    var first by remember { mutableStateOf("") }
    var second by remember { mutableStateOf("") }
    var start by remember { mutableStateOf("") }
    var end by remember { mutableStateOf("") }
    var review by remember { mutableStateOf<AdminOperation?>(null) }
    var error by remember { mutableStateOf(false) }

    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Text("Lab operations")
        if (kind == null) {
            OperationKind.entries.filter { role in it.roles }.forEach { option ->
                Button(onClick = { kind = option; first = ""; second = ""; start = ""; end = ""; error = false }) {
                    Text(option.title)
                }
            }
        }
        val selected = kind
        if (selected != null && review == null) {
            Text(selected.title)
            OutlinedTextField(first, { first = it.take(16) }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                label = { Text(if (selected == OperationKind.CREATE) "Accepted estimate ID" else "Service ID") })
            if (selected == OperationKind.ASSIGN || selected == OperationKind.INSPECT) {
                OutlinedTextField(second, { second = it.take(16) }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                    label = { Text(if (selected == OperationKind.ASSIGN) "Crew ID" else "Property ID") })
            }
            if (selected == OperationKind.SCHEDULE) {
                Text("Eastern date and time with offset, e.g. 2090-02-10T09:00:00-05:00")
                OutlinedTextField(start, { start = it.take(25) }, singleLine = true, label = { Text("Start with offset") })
                OutlinedTextField(end, { end = it.take(25) }, singleLine = true, label = { Text("End with offset") })
            }
            if (error) Text("Check the record IDs and required fields.")
            Button(onClick = {
                review = runCatching {
                    AdminOperation(selected, first.toLong(), second.toLongOrNull(), start, end)
                }.getOrNull()
                error = review == null
            }) { Text("Review change") }
            Button(onClick = { kind = null }) { Text("Cancel change") }
        }
        review?.let { pending ->
            Text("Confirm ${pending.kind.title.lowercase()}")
            Text(pending.preview)
            Button(enabled = !busy, onClick = {
                review = null
                kind = null
                submit(pending)
            }) { Text("Confirm change") }
            Button(enabled = !busy, onClick = { review = null }) { Text("Back to edit") }
        }
    }
}
