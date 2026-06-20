import WelcomeController from './WelcomeController'
import Auth from './Auth'
import DashboardController from './DashboardController'
import TenantController from './TenantController'
import ElectronicPaymentSettingController from './ElectronicPaymentSettingController'

const Controllers = {
    WelcomeController: Object.assign(WelcomeController, WelcomeController),
    Auth: Object.assign(Auth, Auth),
    DashboardController: Object.assign(DashboardController, DashboardController),
    TenantController: Object.assign(TenantController, TenantController),
    ElectronicPaymentSettingController: Object.assign(ElectronicPaymentSettingController, ElectronicPaymentSettingController),
}

export default Controllers