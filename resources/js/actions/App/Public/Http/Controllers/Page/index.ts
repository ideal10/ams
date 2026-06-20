import HomeController from './HomeController'
import PropertyTaxController from './PropertyTaxController'
import ElectronicPaymentController from './ElectronicPaymentController'

const Page = {
    HomeController: Object.assign(HomeController, HomeController),
    PropertyTaxController: Object.assign(PropertyTaxController, PropertyTaxController),
    ElectronicPaymentController: Object.assign(ElectronicPaymentController, ElectronicPaymentController),
}

export default Page