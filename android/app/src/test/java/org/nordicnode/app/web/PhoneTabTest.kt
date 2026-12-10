package org.nordicnode.app.web

import org.junit.Assert.assertEquals
import org.junit.Test

class PhoneTabTest {
    @Test
    fun picksTheTabForEachArea() {
        assertEquals(PhoneTab.HOME, PhoneTab.forPath("/client"))
        assertEquals(PhoneTab.SERVERS, PhoneTab.forPath("/client/servers"))
        assertEquals(PhoneTab.SERVERS, PhoneTab.forPath("/panel"))
        assertEquals(PhoneTab.SERVERS, PhoneTab.forPath("/server/abc123/files"))
        assertEquals(PhoneTab.SERVERS, PhoneTab.forPath("/client/vps/4"))
        assertEquals(PhoneTab.SUPPORT, PhoneTab.forPath("/client/tickets/12"))
        assertEquals(PhoneTab.ACCOUNT, PhoneTab.forPath("/client/profile"))
        assertEquals(PhoneTab.ACCOUNT, PhoneTab.forPath("/account/api"))
        assertEquals(PhoneTab.MORE, PhoneTab.forPath("/client/billing"))
        assertEquals(PhoneTab.MORE, PhoneTab.forPath("/admin/users"))
        assertEquals(PhoneTab.MORE, PhoneTab.forPath("/client/serversx"))
    }
}
