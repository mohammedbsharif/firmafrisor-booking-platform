<template>
  <div class="privacy-dashboard bg-white shadow-sm rounded-lg">
    <!-- Header -->
    <div class="px-6 py-4 border-b border-gray-200">
      <h2 class="text-xl font-semibold text-gray-900">Privacy & Data Management</h2>
      <p class="text-sm text-gray-600 mt-1">
        Manage your personal data and privacy preferences in accordance with GDPR
      </p>
    </div>

    <!-- Loading State -->
    <div v-if="loading" class="p-6 text-center">
      <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mx-auto"></div>
      <p class="text-gray-600 mt-2">Loading privacy information...</p>
    </div>

    <!-- Main Content -->
    <div v-else class="p-6">
      <!-- Privacy Rights Overview -->
      <div class="mb-8">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Your Privacy Rights</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div 
            v-for="right in privacyRights" 
            :key="right.title"
            class="bg-gray-50 p-4 rounded-lg border"
          >
            <h4 class="font-medium text-gray-900 mb-2">{{ right.title }}</h4>
            <p class="text-sm text-gray-600 mb-2">{{ right.description }}</p>
            <span class="text-xs text-blue-600 font-medium">{{ right.article }}</span>
          </div>
        </div>
      </div>

      <!-- Consent Management -->
      <div class="mb-8">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Consent Management</h3>
        <div class="bg-gray-50 p-4 rounded-lg">
          <ConsentManager
            :consent-status="marketingStatus"
            :privacy-settings="privacySettings"
            @update-consent="handleConsentUpdate"
          />
        </div>
      </div>

      <!-- Privacy Settings -->
      <div class="mb-8">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Privacy Preferences</h3>
        <div class="bg-gray-50 p-4 rounded-lg">
          <PrivacySettings
            :settings="privacySettings"
            @update-settings="handleSettingsUpdate"
          />
        </div>
      </div>

      <!-- Data Subject Requests -->
      <div class="mb-8">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Data Requests</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
          <button
            @click="showDataExportModal = true"
            class="bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg p-4 text-left transition-colors"
          >
            <div class="flex items-center">
              <svg class="w-5 h-5 text-blue-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
              </svg>
              <div>
                <div class="font-medium text-gray-900">Download Data</div>
                <div class="text-sm text-gray-600">Export your personal data</div>
              </div>
            </div>
          </button>

          <button
            @click="showDataCorrectionModal = true"
            class="bg-green-50 hover:bg-green-100 border border-green-200 rounded-lg p-4 text-left transition-colors"
          >
            <div class="flex items-center">
              <svg class="w-5 h-5 text-green-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
              </svg>
              <div>
                <div class="font-medium text-gray-900">Correct Data</div>
                <div class="text-sm text-gray-600">Update incorrect information</div>
              </div>
            </div>
          </button>

          <button
            @click="showAccountDeletionModal = true"
            class="bg-red-50 hover:bg-red-100 border border-red-200 rounded-lg p-4 text-left transition-colors"
          >
            <div class="flex items-center">
              <svg class="w-5 h-5 text-red-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
              </svg>
              <div>
                <div class="font-medium text-gray-900">Delete Account</div>
                <div class="text-sm text-gray-600">Request account deletion</div>
              </div>
            </div>
          </button>

          <button
            @click="showConsentHistoryModal = true"
            class="bg-purple-50 hover:bg-purple-100 border border-purple-200 rounded-lg p-4 text-left transition-colors"
          >
            <div class="flex items-center">
              <svg class="w-5 h-5 text-purple-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
              </svg>
              <div>
                <div class="font-medium text-gray-900">Consent History</div>
                <div class="text-sm text-gray-600">View consent changes</div>
              </div>
            </div>
          </button>
        </div>

        <!-- Recent Requests -->
        <div v-if="dataRequests.length > 0" class="mt-6">
          <h4 class="font-medium text-gray-900 mb-3">Recent Requests</h4>
          <div class="space-y-3">
            <div 
              v-for="request in dataRequests.slice(0, 5)" 
              :key="request.id"
              class="flex items-center justify-between p-3 bg-white border rounded-lg"
            >
              <div>
                <div class="font-medium text-gray-900">{{ request.type_label }}</div>
                <div class="text-sm text-gray-600">{{ formatDate(request.created_at) }}</div>
              </div>
              <div class="flex items-center">
                <span 
                  :class="getStatusBadgeClass(request.status)"
                  class="px-2 py-1 text-xs font-medium rounded-full"
                >
                  {{ request.status_label }}
                </span>
                <button 
                  v-if="request.status === 'completed' && request.type === 'portability'"
                  @click="downloadExport(request.id)"
                  class="ml-2 text-blue-600 hover:text-blue-800 text-sm"
                >
                  Download
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Compliance Status -->
      <div class="mb-8">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Compliance Status</h3>
        <div class="bg-gray-50 p-4 rounded-lg">
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="text-center">
              <div class="text-2xl font-bold text-green-600">{{ complianceStatus.customer.has_gdpr_consent ? '✓' : '✗' }}</div>
              <div class="text-sm text-gray-600">GDPR Consent</div>
            </div>
            <div class="text-center">
              <div class="text-2xl font-bold text-blue-600">{{ Object.keys(consents).length }}</div>
              <div class="text-sm text-gray-600">Active Consents</div>
            </div>
            <div class="text-center">
              <div class="text-2xl font-bold text-purple-600">{{ dataRequests.length }}</div>
              <div class="text-sm text-gray-600">Data Requests</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Modals -->
    <DataExportModal
      v-if="showDataExportModal"
      @close="showDataExportModal = false"
      @submit="handleDataExportRequest"
    />

    <DataCorrectionModal
      v-if="showDataCorrectionModal"
      :customer="customer"
      @close="showDataCorrectionModal = false"
      @submit="handleDataCorrectionRequest"
    />

    <AccountDeletionModal
      v-if="showAccountDeletionModal"
      :customer="customer"
      @close="showAccountDeletionModal = false"
      @submit="handleAccountDeletionRequest"
    />

    <ConsentHistoryModal
      v-if="showConsentHistoryModal"
      :consent-history="consentHistory"
      @close="showConsentHistoryModal = false"
    />
  </div>
</template>

<script>
import { ref, onMounted, computed } from 'vue'
import ConsentManager from './ConsentManager.vue'
import PrivacySettings from './PrivacySettings.vue'
import DataExportModal from './DataExportModal.vue'
import DataCorrectionModal from './DataCorrectionModal.vue'
import AccountDeletionModal from './AccountDeletionModal.vue'
import ConsentHistoryModal from './ConsentHistoryModal.vue'
import { usePrivacyApi } from '@/composables/usePrivacyApi'
import { useNotifications } from '@/composables/useNotifications'

export default {
  name: 'PrivacyDashboard',
  components: {
    ConsentManager,
    PrivacySettings,
    DataExportModal,
    DataCorrectionModal,
    AccountDeletionModal,
    ConsentHistoryModal,
  },
  setup() {
    const loading = ref(true)
    const customer = ref(null)
    const complianceStatus = ref({})
    const privacySettings = ref({})
    const consents = ref({})
    const marketingStatus = ref({})
    const dataRequests = ref([])
    const consentHistory = ref([])
    const privacyRights = ref({})
    
    // Modal states
    const showDataExportModal = ref(false)
    const showDataCorrectionModal = ref(false)
    const showAccountDeletionModal = ref(false)
    const showConsentHistoryModal = ref(false)
    
    const { privacyApi } = usePrivacyApi()
    const { showNotification } = useNotifications()
    
    const loadPrivacyData = async () => {
      try {
        loading.value = true
        
        const [dashboardData, settingsData, requestsData] = await Promise.all([
          privacyApi.getDashboard(),
          privacyApi.getPrivacySettings(),
          privacyApi.getDataRequests(),
        ])
        
        customer.value = dashboardData.customer
        complianceStatus.value = dashboardData.compliance_status
        privacyRights.value = dashboardData.privacy_rights
        
        privacySettings.value = settingsData.privacy_settings
        consents.value = settingsData.consents
        marketingStatus.value = settingsData.marketing_status
        
        dataRequests.value = requestsData.requests
        
      } catch (error) {
        showNotification('Failed to load privacy data', 'error')
        console.error('Privacy data loading error:', error)
      } finally {
        loading.value = false
      }
    }
    
    const handleConsentUpdate = async (consents) => {
      try {
        await privacyApi.updateMarketingConsent(consents)
        showNotification('Consent preferences updated successfully', 'success')
        await loadPrivacyData() // Reload to get updated data
      } catch (error) {
        showNotification('Failed to update consent preferences', 'error')
      }
    }
    
    const handleSettingsUpdate = async (settings) => {
      try {
        await privacyApi.updatePrivacySettings(settings)
        showNotification('Privacy settings updated successfully', 'success')
        await loadPrivacyData()
      } catch (error) {
        showNotification('Failed to update privacy settings', 'error')
      }
    }
    
    const handleDataExportRequest = async (requestData) => {
      try {
        const response = await privacyApi.requestDataExport(requestData)
        showNotification(`Data export request submitted. Request ID: ${response.request_id}`, 'success')
        showDataExportModal.value = false
        await loadPrivacyData()
      } catch (error) {
        showNotification('Failed to submit data export request', 'error')
      }
    }
    
    const handleDataCorrectionRequest = async (requestData) => {
      try {
        const response = await privacyApi.requestDataCorrection(requestData)
        showNotification(`Data correction request submitted. Request ID: ${response.request_id}`, 'success')
        showDataCorrectionModal.value = false
        await loadPrivacyData()
      } catch (error) {
        showNotification('Failed to submit data correction request', 'error')
      }
    }
    
    const handleAccountDeletionRequest = async (requestData) => {
      try {
        const response = await privacyApi.requestAccountDeletion(requestData)
        showNotification(`Account deletion request submitted. Request ID: ${response.request_id}`, 'success')
        showAccountDeletionModal.value = false
        await loadPrivacyData()
      } catch (error) {
        showNotification('Failed to submit account deletion request', 'error')
      }
    }
    
    const downloadExport = async (requestId) => {
      try {
        const response = await privacyApi.downloadExport(requestId)
        window.open(response.download_url, '_blank')
      } catch (error) {
        showNotification('Failed to download export', 'error')
      }
    }
    
    const loadConsentHistory = async () => {
      try {
        const response = await privacyApi.getConsentHistory()
        consentHistory.value = response.consent_history
        showConsentHistoryModal.value = true
      } catch (error) {
        showNotification('Failed to load consent history', 'error')
      }
    }
    
    const formatDate = (date) => {
      return new Date(date).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      })
    }
    
    const getStatusBadgeClass = (status) => {
      const classes = {
        pending: 'bg-yellow-100 text-yellow-800',
        in_progress: 'bg-blue-100 text-blue-800',
        completed: 'bg-green-100 text-green-800',
        rejected: 'bg-red-100 text-red-800',
        expired: 'bg-gray-100 text-gray-800',
      }
      return classes[status] || 'bg-gray-100 text-gray-800'
    }
    
    onMounted(() => {
      loadPrivacyData()
    })
    
    return {
      loading,
      customer,
      complianceStatus,
      privacySettings,
      consents,
      marketingStatus,
      dataRequests,
      consentHistory,
      privacyRights,
      showDataExportModal,
      showDataCorrectionModal,
      showAccountDeletionModal,
      showConsentHistoryModal,
      handleConsentUpdate,
      handleSettingsUpdate,
      handleDataExportRequest,
      handleDataCorrectionRequest,
      handleAccountDeletionRequest,
      downloadExport,
      loadConsentHistory,
      formatDate,
      getStatusBadgeClass,
    }
  },
}
</script>

<style scoped>
.privacy-dashboard {
  min-height: 600px;
}
</style>